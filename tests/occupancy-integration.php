<?php
/**
 * Exercise the admin and public occupancy views with real WP post/meta queries.
 * Run with wp --skip-plugins --skip-themes eval-file tests/occupancy-integration.php.
 */
use RRZE\RSVP\Functions;
use RRZE\RSVP\PublicDisplay;

if (!defined('WP_CLI') || !WP_CLI) {
    throw new RuntimeException('Run this test through WP-CLI.');
}
require_once dirname(__DIR__) . '/includes/RoomSlots.php';
require_once dirname(__DIR__) . '/includes/Functions.php';
require_once dirname(__DIR__) . '/includes/PublicDisplay.php';
foreach (['room', 'seat', 'booking'] as $type) {
    if (!post_type_exists($type)) {
        register_post_type($type);
    }
}

/**
 * Create a published fixture. Track its ID so failures also clean up.
 *
 * @param string $type Room, seat or booking.
 * @param array $meta Initial booking or schedule metadata.
 * @param array $ids Created post IDs, in creation order.
 * @return int New post ID.
 */
function occupancyFixture(string $type, array $meta, array &$ids): int
{
    $id = wp_insert_post(['post_type' => $type, 'post_status' => 'publish',
        'post_title' => 'RSVP occupancy test', 'meta_input' => $meta], true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $ids[] = $id;
    return $id;
}

$ids = [];
try {
    $day = current_time('Y-m-d');
    $rules = [];
    for ($hour = 6; $hour < 13; ++$hour) {
        $rules[] = ['rrze-rsvp-room-weekday' => [current_time('N')],
            'rrze-rsvp-room-starttime' => sprintf('%02d:00', $hour),
            'rrze-rsvp-room-endtime' => sprintf('%02d:00', $hour + 1)];
    }
    $room = occupancyFixture('room', ['rrze-rsvp-room-timeslots' => $rules], $ids);
    $seat = occupancyFixture('seat', ['rrze-rsvp-seat-room' => $room], $ids);
    $hold = occupancyFixture('booking', [
        'rrze-rsvp-booking-seat' => $seat,
        'rrze-rsvp-booking-start' => strtotime("$day 06:00 UTC"),
        'rrze-rsvp-booking-end' => strtotime("$day 07:00 UTC"),
        'rrze-rsvp-booking-status' => 'booked',
    ], $ids);
    foreach (['booked' => false, 'customer-confirmed' => false, 'confirmed' => false,
        'checked-in' => false, 'checked-out' => true, 'cancelled' => true] as $status => $shouldBeFree) {
        update_post_meta($hold, 'rrze-rsvp-booking-status', $status);
        $roomSlots = Functions::getRoomAvailability($room, $day, $day);
        $seatSlots = Functions::getSeatAvailability($seat, $day, $day);
        if (in_array($seat, $roomSlots[$day]['06:00-07:00'] ?? [], true) !== $shouldBeFree
            || in_array('06:00-07:00', $seatSlots[$day] ?? [], true) !== $shouldBeFree) {
            throw new RuntimeException("Room and seat pickers must agree on availability for $status.");
        }
    }
    $otherSeat = occupancyFixture('seat', ['rrze-rsvp-seat-room' => $room], $ids);
    $statuses = ['booked', 'customer-confirmed', 'checked-in', 'confirmed', 'confirmed', 'confirmed', 'confirmed'];
    $bookingIds = [];
    foreach ($rules as $index => $rule) {
        $bookingIds[] = occupancyFixture('booking', [
            'rrze-rsvp-booking-seat' => $seat,
            'rrze-rsvp-booking-start' => strtotime($day . ' ' . $rule['rrze-rsvp-room-starttime'] . ' UTC'),
            'rrze-rsvp-booking-end' => strtotime($day . ' ' . $rule['rrze-rsvp-room-endtime'] . ' UTC'),
            'rrze-rsvp-booking-status' => $statuses[$index],
        ], $ids);
    }
    $matrix = Functions::getOccupancyByRoomIdAdmin($room);
    $expected = ['pending', 'pending', 'checked-in', 'confirmed', 'confirmed', 'confirmed', 'confirmed'];
    if (array_values($matrix[$seat]) !== $expected || array_unique(array_values($matrix[$otherSeat])) !== ['available']) {
        throw new RuntimeException('All seven daily bookings must appear, with only the other seat free.');
    }

    $document = new DOMDocument();
    $document->loadHTML('<meta charset="utf-8">' . Functions::getOccupancyByRoomIdHTML($room, false));
    $xpath = new DOMXPath($document);
    if ($xpath->query('//table/thead/tr/th[@scope="col"]')->length !== count($rules) + 1
        || $xpath->query('//table/tbody/tr/th[@scope="row"]')->length !== 2) {
        throw new RuntimeException('The public table must identify the seat and time slot headers.');
    }
    foreach ([1 => __('Unavailable', 'rrze-rsvp'), 2 => __('Free', 'rrze-rsvp')] as $row => $label) {
        $cells = $xpath->query("//table/tbody/tr[$row]/td");
        if ($cells->length !== count($rules)) {
            throw new RuntimeException('Each seat must have one status per time slot.');
        }
        foreach ($cells as $cell) {
            if (trim($cell->textContent) !== $label) {
                throw new RuntimeException('Public occupancy must provide the translated status without an icon font.');
            }
        }
    }

    update_post_meta($room, 'rrze-rsvp-room-days-closed', $day);
    $closed = Functions::getOccupancyByRoomIdAdmin($room);
    if ($closed[$seat] !== $matrix[$seat] || array_unique(array_values($closed[$otherSeat])) !== ['unscheduled']) {
        throw new RuntimeException('A closure must retain real bookings without offering other seats.');
    }
    wp_trash_post($bookingIds[0]);
    if (in_array('06:00 - 07:00', Functions::getOccupancyByRoomIdAdmin($room)['room_slots'], true)) {
        throw new RuntimeException('A closing day must not list intervals without bookings.');
    }

    // Local midnight in Berlin is still the previous UTC day. Only tomorrow's
    // one-off rule may appear, even when the real server day differs.
    $berlin = new DateTimeZone('Europe/Berlin');
    $midnight = new DateTimeImmutable('2026-10-25 00:05', $berlin);
    $tomorrow = $midnight->modify('+1 day');
    $startOfDay = strtotime($tomorrow->format('Y-m-d') . ' 00:00 UTC');
    $rule = [
        'rrze-rsvp-room-weekday' => [$tomorrow->format('N')],
        'rrze-rsvp-room-starttime' => '08:00',
        'rrze-rsvp-room-endtime' => '09:00',
        'rrze-rsvp-room-timeslot-valid-from' => $startOfDay,
        'rrze-rsvp-room-timeslot-valid-to' => $startOfDay,
    ];
    $displayRoom = occupancyFixture('room', ['rrze-rsvp-room-timeslots' => [$rule]], $ids);
    $reservedSeat = occupancyFixture('seat', ['rrze-rsvp-seat-room' => $displayRoom], $ids);
    for ($n = 2; $n <= 10; ++$n) {
        occupancyFixture('seat', ['rrze-rsvp-seat-room' => $displayRoom], $ids);
    }
    occupancyFixture('booking', [
        'rrze-rsvp-booking-seat' => $reservedSeat,
        'rrze-rsvp-booking-start' => $startOfDay + 8 * HOUR_IN_SECONDS,
        'rrze-rsvp-booking-end' => $startOfDay + 9 * HOUR_IN_SECONDS,
        'rrze-rsvp-booking-status' => 'customer-confirmed',
    ], $ids);
    $next = PublicDisplay::snapshot($displayRoom, 'occupancy_nextavailable', $midnight, 1);
    $rest = PublicDisplay::snapshot($displayRoom, 'occupancy_nextavailable', $midnight, 1, 2);
    if ($next['date'] !== $tomorrow->format('Y-m-d') || $next['free'] !== 9 || $next['pages'] !== 2
        || count($next['seats']) !== 8 || count($rest['seats']) !== 2 || $rest['total'] !== 10) {
        throw new RuntimeException('Future availability must include every seat and respect pending bookings.');
    }
    $afterEnd = $tomorrow->setTime(9, 0);
    if (PublicDisplay::snapshot($displayRoom, 'occupancy_nextavailable', $midnight, 0)
        || PublicDisplay::snapshot($displayRoom, 'occupancy_now', $afterEnd, 1)
        || PublicDisplay::snapshot($displayRoom, 'occupancy_nextavailable', $afterEnd, 7)
        || !PublicDisplay::snapshot($displayRoom, 'occupancy', $afterEnd, 0)) {
        throw new RuntimeException('The display must distinguish the whole day, ended slots and the next bookable day.');
    }
    echo "Occupancy integration passed.\n";
} finally {
    foreach (array_reverse($ids) as $id) {
        wp_delete_post($id, true);
    }
}
