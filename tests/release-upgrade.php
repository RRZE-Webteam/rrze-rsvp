<?php
/**
 * Exercise the real plugin hooks across an upgrade and a guarded rollback.
 * Run the phases from docs/rollout.md on a disposable, otherwise empty site.
 * Fixtures intentionally survive between CLI processes. Discard the site afterwards.
 */
use RRZE\RSVP\Courses\{BookingService, Model, Repository};
use RRZE\RSVP\Functions;
use function RRZE\RSVP\plugin;

if (!defined('WP_CLI') || !WP_CLI || !defined('RRZE_RSVP_ROLLOUT_TEST') || RRZE_RSVP_ROLLOUT_TEST !== true
    || wp_get_environment_type() !== 'local' || !is_multisite() || !current_user_can('manage_options')) {
    throw new RuntimeException('Use an explicitly opted-in local multisite with a test administrator.');
}
add_filter('pre_wp_mail', '__return_true', PHP_INT_MAX);

/**
 * Stop the release rehearsal at the first incorrect state.
 *
 * @param bool $ok Required invariant.
 * @param string $message Error without personal data.
 * @return void
 */
function rolloutCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

/**
 * Insert a labelled synthetic post using the currently installed plugin.
 *
 * @param string $type Registered post type.
 * @param array $meta Post metadata for this fixture.
 * @return int Created post ID.
 */
function rolloutPost(string $type, array $meta = []): int
{
    $id = wp_insert_post(['post_type' => $type, 'post_status' => 'publish',
        'post_title' => '[RSVP rollout] ' . $type, 'meta_input' => $meta], true);
    rolloutCheck(is_int($id) && $id > 0, "Could not create $type.");
    return $id;
}

/**
 * Read legacy properties that must survive both code switches unchanged.
 *
 * @param int $booking Published room booking ID.
 * @return array Stable properties including the seat URL, QR and a customer action link.
 */
function rolloutRoom(int $booking): array
{
    $data = Functions::getBooking($booking);
    rolloutCheck(($data['guest_email'] ?? '') === 'fixture@example.invalid' && $data['status'] === 'confirmed',
        'Existing confirmed booking could not be read.');
    $seat = (int) $data['seat'];
    $room = (int) $data['room'];
    $qr = do_shortcode("[rsvp-qr seat=$seat]");
    // TCPDF chooses QR masks randomly. The payload must be stable across renders.
    rolloutCheck(str_contains($qr, '<svg') && preg_match('~<desc>([^<]+)</desc>~', $qr, $match)
        && html_entity_decode($match[1], ENT_XML1, 'UTF-8') === get_permalink($seat), 'Seat QR was lost.');
    rolloutCheck(str_contains(do_shortcode("[rsvp-availability room=$room days=7]"), '11:00-12:00'),
        'Availability does not include the free slot.');
    $GLOBALS['post'] = get_post($room);
    rolloutCheck(str_contains(do_shortcode("[rsvp-booking room=$room]"), 'name="rsvp_room"'), 'Booking form missing.');
    return [$room, $seat, $data['start'], $data['end'], get_permalink($seat),
        Functions::bookingReplyUrl('cancel', $booking . '-' . $data['start'] . '-customer', $booking)];
}

global $wpdb;
$phase = $args[0] ?? '';
$state = get_option('rrze_rsvp_rollout_fixture', []);
$legacy = in_array($phase, ['legacy', 'rollback'], true);
rolloutCheck(plugin()->getVersion() === ($legacy ? '2.11.8' : '3.0.0'), 'Wrong plugin version for this phase.');
if ($phase === 'legacy') {
    rolloutCheck(!$state && !$wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type IN
        ('room','seat','booking','rsvp_course','rsvp_course_date') LIMIT 1"), 'Start with an empty RSVP site.');
    $day = current_datetime()->modify('+2 days');
    $slots = [];
    foreach ([10, 11] as $hour) {
        $slots[] = ['rrze-rsvp-room-weekday' => [$day->format('N')],
            'rrze-rsvp-room-starttime' => $hour . ':00', 'rrze-rsvp-room-endtime' => ($hour + 1) . ':00'];
    }
    $room = rolloutPost('room', ['rrze-rsvp-room-bookingmode' => 'reservation',
        'rrze-rsvp-room-days-in-advance' => 7, 'rrze-rsvp-room-timeslots' => $slots]);
    $seat = rolloutPost('seat', ['rrze-rsvp-seat-room' => $room]);
    $start = strtotime($day->format('Y-m-d') . ' 10:00 UTC');
    $booking = rolloutPost('booking', ['rrze-rsvp-booking-seat' => $seat,
        'rrze-rsvp-booking-status' => 'confirmed', 'rrze-rsvp-booking-start' => $start,
        'rrze-rsvp-booking-end' => $start + HOUR_IN_SECONDS,
        'rrze-rsvp-booking-guest-email' => Functions::crypt('fixture@example.invalid')]);
    $state = ['booking' => $booking, 'room' => rolloutRoom($booking)];
} elseif ($phase === 'roles') {
    foreach (['rrze/rsvp', 'rrze-rsvp/course-booking'] as $name) {
        rolloutCheck(WP_Block_Type_Registry::get_instance()->is_registered($name), "Missing block $name.");
    }
    foreach (['administrator', 'editor', 'booking'] as $name) {
        $role = get_role($name);
        foreach (['edit_rooms', 'edit_seats', 'edit_bookings', 'edit_rsvp_courses'] as $cap) {
            rolloutCheck($role && $role->has_cap($cap), "$name is missing $cap.");
        }
        rolloutCheck($name === 'administrator' || !$role->has_cap('read_customer_phone'), 'Unexpected phone access.');
    }
    echo "Multisite role checks passed.\n";
    return;
} else {
    $previous = ['upgrade' => 'legacy', 'rollback' => 'upgrade', 'restore' => 'rollback'];
    rolloutCheck(isset($previous[$phase]) && ($state['phase'] ?? '') === $previous[$phase], 'Wrong phase order.');
    rolloutCheck(rolloutRoom($state['booking']) === $state['room'], 'Legacy room, QR or action link changed.');
}

if ($phase === 'upgrade') {
    $service = new BookingService();
    $course = rolloutPost(Model::COURSE_TYPE);
    rolloutCheck(!is_wp_error($service->saveCourseSettings($course, ['auto_confirm' => true])), 'Course setup failed.');
    $date = $service->saveOccurrence($course, ['start' => time() + DAY_IN_SECONDS,
        'end' => time() + DAY_IN_SECONDS + 3600, 'location' => 'QA', 'capacity' => 3]);
    rolloutCheck(!is_wp_error($date), 'Could not create a course date.');
    foreach (['confirmed', 'cancelled'] as $status) {
        $result = $service->book($date['id'], ['firstname' => 'QA', 'lastname' => 'Test',
            'email' => "$status@example.invalid", 'consent' => true], wp_generate_uuid4(), true);
        rolloutCheck(!is_wp_error($result), 'Could not reserve a course seat.');
        $id = $result['id'];
        if ($status === 'cancelled') {
            rolloutCheck(!is_wp_error($service->cancel($id)), 'Could not cancel fixture.');
            // Age the creation date past the 2.11.8 cancellation cleanup threshold.
            rolloutCheck(1 === $wpdb->update($wpdb->posts, ['post_date' => current_datetime()->modify('-2 days')->format('Y-m-d H:i:s')],
                ['ID' => $id]), 'Could not age cancelled fixture.');
        } else {
            // Simulate an old start in the field read by the legacy four-week cleanup.
            rolloutCheck(1 === $wpdb->update($wpdb->postmeta, ['meta_value' => time() - 35 * DAY_IN_SECONDS],
                ['post_id' => $id, 'meta_key' => 'rrze-rsvp-booking-start']), 'Could not age confirmed fixture.');
        }
        clean_post_cache($id);
        $state['courses'][$id] = $status;
    }
}

if (in_array($phase, ['upgrade', 'rollback', 'restore'], true)) {
    // Refuse to run maintenance on a site that has acquired any unrelated bookings.
    $ids = array_merge([$state['booking']], array_keys($state['courses']));
    $all = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'booking'");
    rolloutCheck(count($all) === count($ids) && !array_diff($all, $ids), 'Unexpected booking on test site.');
    $control = rolloutPost('booking', ['rrze-rsvp-booking-status' => 'checked-out',
        'rrze-rsvp-booking-start' => time() - 35 * DAY_IN_SECONDS]);
    $userId = get_current_user_id();
    wp_set_current_user(0);
    try {
        do_action('rrze_rsvp_every5minutes_event');
        do_action('rrze_rsvp_daily_event');
    } finally {
        wp_set_current_user($userId);
    }
    if (!$legacy) {
        rolloutCheck(wp_next_scheduled('rrze_rsvp_every5minutes_event') && wp_next_scheduled('rrze_rsvp_daily_event'),
            'Missing scheduled events.');
        rolloutCheck(!get_option('rrze_rsvp_course_expiry_error') && !get_option('rrze_rsvp_course_retention_error'),
            'Course maintenance failed.');
    }
    rolloutCheck(!get_post($control), 'The daily room cleanup did not run.');
    rolloutCheck(rolloutRoom($state['booking']) === $state['room'], 'Cron changed the future room booking.');
    foreach ($state['courses'] as $id => $status) {
        rolloutCheck(get_post_status($id) === 'publish' && get_post_meta($id, 'rrze-rsvp-booking-status', true) === $status,
            'Course booking lost or changed during maintenance.');
        if (!$legacy) {
            $record = (new Repository())->getBooking($id);
            rolloutCheck(!is_wp_error($record) && $record['guest_email'] === "$status@example.invalid",
                'Course registration no longer readable.');
        }
    }
}
$state['phase'] = $phase;
update_option('rrze_rsvp_rollout_fixture', $state, false);
echo "RSVP release rehearsal passed: $phase.\n";
