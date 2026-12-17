<?php

declare(strict_types=1);

$icon = $args['icon'] ?? '';

$paths = [
    'dashboard' => 'M4 5h7v7H4V5Zm9 0h7v4h-7V5ZM14 11h7v8h-7v-8ZM4 14h7v5H4v-5Z',
    'folder'         => 'M5 8h4l1.5 2H19a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z',
    'organizations'  => 'M4 21V10l8-4 8 4v11M8 21v-5h8v5M10 14h4',
    'contacts'  => 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0ZM5 20v-.8c0-2.8 3.1-4.7 7-4.7s7 1.9 7 4.7V20H5Z',
    'projects'  => 'M4 6a2 2 0 0 1 2-2h4l1 2h9a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6Z',
    'calendar'  => 'M8 3v3M16 3v3M5 9h14M6 6h12a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1Z',
    'tasks'     => 'M9 6h11M9 12h11M9 18h11M5 6h.01M5 12h.01M5 18h.01',
    'reports'   => 'M6 19V11M12 19V5M18 19v-8',
    'finances'  => 'M12 3v18M5 10h4a3 3 0 0 1 3 3v0a3 3 0 0 1-3 3H7l-2 3M19 10h-4a3 3 0 0 0-3 3v0a3 3 0 0 0 3 3h2l2 3',
    'access'    => 'M12 3l8 4.5V12c0 4.4-3.4 7.9-8 9-4.6-1.1-8-4.6-8-9V7.5L12 3ZM12 11v4M12 8h.01',
];

if (!isset($paths[$icon])) {
    return;
}
?>
<svg class="crm-sidebar__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <path
        d="<?php echo esc_attr($paths[$icon]); ?>"
        stroke="currentColor"
        stroke-width="1.5"
        stroke-linecap="round"
        stroke-linejoin="round"
    />
</svg>