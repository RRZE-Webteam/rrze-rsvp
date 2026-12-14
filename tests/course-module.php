<?php

/** Verify capability repair on reactivation and isolated multisite initialization. */
declare(strict_types=1);

namespace {
    define('ABSPATH', dirname(__DIR__) . '/');
    define('CORONA_MODE', true); // Exercise the optional phone capability and its exclusions.
    $moduleSite = 1;
    $moduleStack = [];
    $moduleOptions = [];
    $moduleRoles = [];

    /** In-memory WordPress role with observable writes. */
    final class ModuleTestRole
    {
        public array $caps = [];
        public int $writes = 0;
        /** @param string $cap Capability. @return bool Whether granted. */
        public function has_cap(string $cap): bool { return !empty($this->caps[$cap]); }
        /** @param string $cap Capability. @return void Grant once. */
        public function add_cap(string $cap): void { $this->caps[$cap] = true; $this->writes++; }
    }
    /** @param string $text Role label. @return string Original label. */
    function __(string $text): string { return $text; }
    /** @param string $name Role name. @param string $label Label. @param array $caps Base rights. @return void Create a site-local role. */
    function add_role(string $name, string $label, array $caps): void
    {
        $role = new ModuleTestRole();
        $role->caps = $caps;
        $GLOBALS['moduleRoles'][$GLOBALS['moduleSite']][$name] = $role;
    }
    /** @param object $args Registered post type options. @return object Representative WordPress primitive and custom capabilities. */
    function get_post_type_capabilities(object $args): object
    {
        $plural = $args->capability_type[1];
        return (object) (['edit_posts' => "edit_$plural", 'edit_others_posts' => "edit_others_$plural"] + $args->capabilities);
    }
    /** @param string $type Post type. @return object Registered course capabilities. */
    function get_post_type_object(string $type): object
    {
        return (object) ['cap' => (object) ['edit_posts' => 'edit_rsvp_courses', 'edit_others_posts' => 'edit_others_rsvp_courses', 'create_posts' => 'edit_rsvp_courses']];
    }
    /** @param string $name Role. @return ModuleTestRole|null Site-local role. */
    function get_role(string $name): ?ModuleTestRole { return $GLOBALS['moduleRoles'][$GLOBALS['moduleSite']][$name] ?? null; }
    /** @param string $name Option. @param mixed $default Default. @return mixed Site-local value. */
    function get_option(string $name, $default = false) { return $GLOBALS['moduleOptions'][$GLOBALS['moduleSite']][$name] ?? $default; }
    /** @param string $name Option. @param mixed $value Value. @param bool $autoload Autoload. @return void */
    function update_option(string $name, $value, bool $autoload): void { $GLOBALS['moduleOptions'][$GLOBALS['moduleSite']][$name] = $value; }
    /** @param int $site New site. @return void Preserve caller context. */
    function switch_to_blog(int $site): void { $GLOBALS['moduleStack'][] = $GLOBALS['moduleSite']; $GLOBALS['moduleSite'] = $site; }
    /** @return void Restore caller context. */
    function restore_current_blog(): void { $GLOBALS['moduleSite'] = array_pop($GLOBALS['moduleStack']); }
    /** @param bool $condition Expected invariant. @param string $message Failure detail. @return void */
    function moduleAssert(bool $condition, string $message): void { if (!$condition) { throw new \RuntimeException($message); } }

    require_once dirname(__DIR__) . '/includes/Capabilities.php';
    require_once dirname(__DIR__) . '/includes/Users.php';
    require_once dirname(__DIR__) . '/includes/Courses/Model.php';
    require_once dirname(__DIR__) . '/includes/Courses/Module.php';
    foreach ([1, 2, 3] as $site) {
        $moduleRoles[$site] = ['administrator' => new ModuleTestRole(), 'editor' => new ModuleTestRole()];
    }
    $module = new \RRZE\RSVP\Courses\Module();
    $module->upgradeRoles();
    foreach ($moduleRoles[1] as $role) {
        moduleAssert($role->has_cap('edit_rsvp_courses') && $role->has_cap('edit_bookings')
            && $role->has_cap('edit_rooms') && $role->has_cap('edit_seats'), 'A site without activation needs all RSVP rights.');
    }
    moduleAssert(!get_role('editor')->has_cap('read_customer_phone'), 'Course upgrade must preserve the legacy phone restriction.');
    unset(get_role('editor')->caps['edit_others_bookings'], get_role('editor')->caps['edit_rooms'], get_role('booking')->caps['edit_rsvp_courses']);
    $writes = get_role('editor')->writes;
    $module->upgradeRoles();
    moduleAssert(get_role('editor')->writes === $writes, 'Normal initialization must not rewrite existing capabilities.');
    moduleAssert(!get_role('editor')->has_cap('edit_others_bookings') && !get_role('booking')->has_cap('edit_rsvp_courses'),
        'Revoked booking and course rights must stay revoked after init.');
    unset($moduleRoles[1]['booking']);
    $module->upgradeRoles();
    moduleAssert(get_role('booking')->has_cap('edit_rsvp_courses') && get_role('booking')->has_cap('edit_rooms')
        && get_role('booking')->has_cap('edit_seats') && !get_role('booking')->has_cap('read_customer_phone'),
        'The recreated agent needs room, seat and course rights but no telephone access.');
    moduleAssert(!get_role('editor')->has_cap('edit_others_bookings') && !get_role('editor')->has_cap('edit_rooms'),
        'Recreating the booking role must preserve editor customization.');
    $module->initializeSite((object) ['blog_id' => 2]);
    moduleAssert($moduleSite === 1, 'New-site initialization must restore the current website.');
    foreach (['administrator', 'editor', 'booking'] as $name) {
        $role = $moduleRoles[2][$name];
        foreach (['edit_bookings', 'edit_rooms', 'edit_seats', 'edit_rsvp_courses'] as $cap) {
            moduleAssert($role->has_cap($cap), "New-site $name must have $cap.");
        }
        moduleAssert($role->has_cap('read_customer_phone') === ($name === 'administrator'), 'Only administrators receive the phone capability.');
    }
    moduleAssert(($moduleOptions[2]['rrze_rsvp_courses_version'] ?? 0) === 1, 'Upgrade version must be local to the new website.');
    switch_to_blog(3);
    RRZE\RSVP\Users::addRoleCaps();
    RRZE\RSVP\Users::createBookingRole();
    unset(get_role('editor')->caps['edit_seats'], get_role('booking')->caps['edit_rooms']);
    $module->upgradeRoles();
    moduleAssert(get_role('editor')->has_cap('edit_rsvp_courses') && !get_role('editor')->has_cap('edit_seats')
        && !get_role('booking')->has_cap('edit_rooms'), 'Upgrading an existing installation must preserve revoked legacy rights.');
    restore_current_blog();
    echo "Course capability repair and multisite initialization tests passed.\n";
}
