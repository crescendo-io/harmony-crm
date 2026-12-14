<?php

declare(strict_types=1);

/** @var array<string, mixed> $args */
$role = is_array($args['role'] ?? null) ? $args['role'] : [];
$is_template = !empty($args['is_template']);
$slug = (string) ($role['slug'] ?? '');
$name = (string) ($role['name'] ?? '');
$users_count = (int) ($role['users_count'] ?? 0);
$permissions = is_array($role['permissions'] ?? null) ? $role['permissions'] : [];
$permission_defs = harmony_crm_get_permission_definitions();
$scope_defs = harmony_crm_get_data_scope_definitions();
$data_scope = harmony_crm_normalize_data_scope((string) ($role['data_scope'] ?? 'self'));
$scope_label = (string) ($scope_defs[$data_scope] ?? '');
$access_mode_defs = harmony_crm_get_access_mode_definitions();
$access_mode = harmony_crm_normalize_access_mode((string) ($role['access_mode'] ?? 'read_write'));
$access_mode_label = (string) ($access_mode_defs[$access_mode] ?? '');
$active_labels = [];

foreach ($permission_defs as $key => $label) {
    if (!empty($permissions[$key])) {
        $active_labels[] = $label;
    }
}
if (!empty($permissions['manage_access'])) {
    $active_labels[] = __('Administration', 'default');
}
?>
<article
    class="access-roles__card"
    data-access-role-card
    <?php echo $is_template ? 'data-access-role-card-template' : ''; ?>
    data-role-slug="<?php echo esc_attr($slug); ?>"
>
    <header class="access-roles__card-head">
        <h3 class="access-roles__card-title" data-access-role-name><?php echo esc_html($name); ?></h3>
        <?php if ($scope_label !== '' || $access_mode_label !== '') : ?>
            <p class="access-roles__card-scope" data-access-role-scope-label>
                <?php
                $meta_parts = array_filter([$scope_label, $access_mode_label]);
                echo esc_html(implode(' · ', $meta_parts));
                ?>
            </p>
        <?php endif; ?>
        <p class="access-roles__card-meta">
            <span data-access-role-users-count><?php echo esc_html((string) $users_count); ?></span>
            <?php esc_html_e('utilisateur(s)', 'default'); ?>
        </p>
    </header>
    <ul class="access-roles__card-perms" data-access-role-perms-list>
        <?php if ($active_labels === []) : ?>
            <li class="access-roles__card-perm access-roles__card-perm--muted">
                <?php esc_html_e('Aucune page', 'default'); ?>
            </li>
        <?php else : ?>
            <?php foreach ($active_labels as $label) : ?>
                <li class="access-roles__card-perm"><?php echo esc_html($label); ?></li>
            <?php endforeach; ?>
        <?php endif; ?>
    </ul>
    <footer class="access-roles__card-actions">
        <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-access-role-edit>
            <?php esc_html_e('Modifier', 'default'); ?>
        </button>
        <button type="button" class="crm-modal__btn crm-modal__btn--ghost crm-modal__btn--danger" data-access-role-delete>
            <?php esc_html_e('Supprimer', 'default'); ?>
        </button>
    </footer>
</article>