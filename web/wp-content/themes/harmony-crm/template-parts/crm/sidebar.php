<?php

declare(strict_types=1);

$user = wp_get_current_user();
$display_name = $user->display_name ?: $user->user_login;
?>
<aside class="crm-sidebar" aria-label="<?php esc_attr_e('Navigation principale', 'default'); ?>">
    <div class="crm-sidebar__top">
        <a class="crm-sidebar__brand" href="<?php echo esc_url(harmony_crm_get_dashboard_page_url()); ?>">
            <span class="crm-sidebar__brand-mark" aria-hidden="true"></span>
            <span class="crm-sidebar__brand-name"><?php bloginfo('name'); ?></span>
        </a>

        <nav class="crm-sidebar__nav">
            <p class="crm-sidebar__section"><?php esc_html_e('Travail', 'default'); ?></p>
            <ul class="crm-sidebar__menu">
                <?php foreach (harmony_crm_get_app_nav_items_for_current_user() as $item) : ?>
                    <?php
                    $is_active = harmony_crm_is_app_nav_active($item['slug']);
                    $item_class = $is_active ? ' crm-sidebar__link--active' : '';
                    ?>
                    <li>
                        <a
                            class="crm-sidebar__link<?php echo esc_attr($item_class); ?>"
                            href="<?php echo esc_url(harmony_crm_get_app_nav_url($item['slug'])); ?>"
                            <?php echo $is_active ? 'aria-current="page"' : ''; ?>
                        >
                            <?php
                            get_template_part('template-parts/crm/icon', null, ['icon' => $item['icon']]);
                            ?>
                            <span><?php echo esc_html($item['label']); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </div>

    <?php if (harmony_crm_current_user_can_manage_access()) : ?>
        <nav class="crm-sidebar__admin" aria-label="<?php esc_attr_e('Administration', 'default'); ?>">
            <ul class="crm-sidebar__menu">
                <li>
                    <a
                        class="crm-sidebar__link<?php echo harmony_crm_is_access_page_active() ? ' crm-sidebar__link--active' : ''; ?>"
                        href="<?php echo esc_url(harmony_crm_get_access_page_url()); ?>"
                        <?php echo harmony_crm_is_access_page_active() ? 'aria-current="page"' : ''; ?>
                    >
                        <?php get_template_part('template-parts/crm/icon', null, ['icon' => 'access']); ?>
                        <span><?php esc_html_e('Droits et accès', 'default'); ?></span>
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>

    <div class="crm-sidebar__user">
        <div class="crm-sidebar__avatar" aria-hidden="true"><?php echo esc_html(harmony_crm_get_user_initials($user)); ?></div>
        <div class="crm-sidebar__user-meta">
            <span class="crm-sidebar__user-name"><?php echo esc_html($display_name); ?></span>
            <a class="crm-sidebar__logout" href="<?php echo esc_url(wp_logout_url(harmony_crm_get_login_page_url())); ?>">
                <?php esc_html_e('Déconnexion', 'default'); ?>
            </a>
        </div>
    </div>
</aside>