<?php

declare(strict_types=1);

$placeholder = isset($args['placeholder']) && is_string($args['placeholder'])
    ? $args['placeholder']
    : __('Rechercher…', 'default');

?>
<div class="contacts-board__search">
    <span class="contacts-board__search-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/>
            <path d="M20 20l-4.2-4.2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
        </svg>
    </span>
    <input
        type="search"
        class="contacts-board__search-input"
        placeholder="<?php echo esc_attr($placeholder); ?>"
        aria-label="<?php esc_attr_e('Rechercher', 'default'); ?>"
        autocomplete="off"
        spellcheck="false"
        data-board-search
    >
</div>