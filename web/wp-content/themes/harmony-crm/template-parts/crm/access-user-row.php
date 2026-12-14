<?php

declare(strict_types=1);

/** @var array<string, mixed> $args */
$access_user = is_array($args['user'] ?? null) ? $args['user'] : [];
$can_edit_users = !empty($args['can_edit_users']);
$assignable_roles = is_array($args['assignable_roles'] ?? null) ? $args['assignable_roles'] : [];
$user_id = (int) ($access_user['id'] ?? 0);
$initials = (string) ($access_user['initials'] ?? '?');
?>
<tr
    class="access-users__row"
    data-access-user-row
    data-user-id="<?php echo esc_attr((string) $user_id); ?>"
>
    <td class="access-users__cell access-users__cell--member">
        <div class="access-users__member">
            <span class="access-users__avatar" data-access-user-avatar aria-hidden="true"><?php echo esc_html($initials); ?></span>
            <div class="access-users__member-body">
                <?php if ($can_edit_users) : ?>
                    <div class="access-users__inline-fields access-users__inline-fields--name">
                        <input
                            class="access-users__inline-input"
                            type="text"
                            name="first_name"
                            value="<?php echo esc_attr((string) ($access_user['first_name'] ?? '')); ?>"
                            placeholder="<?php esc_attr_e('Prénom', 'default'); ?>"
                            data-access-user-field="first_name"
                            autocomplete="off"
                        >
                        <input
                            class="access-users__inline-input"
                            type="text"
                            name="last_name"
                            value="<?php echo esc_attr((string) ($access_user['last_name'] ?? '')); ?>"
                            placeholder="<?php esc_attr_e('Nom', 'default'); ?>"
                            data-access-user-field="last_name"
                            autocomplete="off"
                        >
                    </div>
                    <span class="access-users__login">@<?php echo esc_html((string) ($access_user['login'] ?? '')); ?></span>
                <?php else : ?>
                    <?php
                    $identity_label = trim((string) ($access_user['first_name'] ?? '') . ' ' . (string) ($access_user['last_name'] ?? ''));
                    if ($identity_label === '') {
                        $identity_label = (string) ($access_user['display_name'] ?? '');
                    }
                    ?>
                    <span class="access-users__name"><?php echo esc_html($identity_label); ?></span>
                    <span class="access-users__login">@<?php echo esc_html((string) ($access_user['login'] ?? '')); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </td>
    <td class="access-users__cell">
        <?php if ($can_edit_users) : ?>
            <input
                class="access-users__inline-input access-users__inline-input--wide"
                type="text"
                name="display_name"
                value="<?php echo esc_attr((string) ($access_user['display_name'] ?? '')); ?>"
                placeholder="<?php esc_attr_e('Nom affiché', 'default'); ?>"
                data-access-user-field="display_name"
                autocomplete="off"
            >
        <?php else : ?>
            <span class="access-users__name"><?php echo esc_html((string) ($access_user['display_name'] ?? '')); ?></span>
        <?php endif; ?>
    </td>
    <td class="access-users__cell access-users__cell--email">
        <?php if ($can_edit_users) : ?>
            <input
                class="access-users__inline-input access-users__inline-input--wide"
                type="email"
                name="email"
                value="<?php echo esc_attr((string) ($access_user['email'] ?? '')); ?>"
                data-access-user-field="email"
                autocomplete="off"
                required
            >
        <?php else : ?>
            <a class="access-users__email" href="<?php echo esc_url('mailto:' . ($access_user['email'] ?? '')); ?>">
                <?php echo esc_html((string) ($access_user['email'] ?? '')); ?>
            </a>
        <?php endif; ?>
    </td>
    <td class="access-users__cell access-users__cell--role">
        <?php if ($can_edit_users && $assignable_roles !== []) : ?>
            <select class="access-users__inline-select" name="role" data-access-user-field="role">
                <?php foreach ($assignable_roles as $role) : ?>
                    <option
                        value="<?php echo esc_attr($role['slug']); ?>"
                        <?php selected((string) ($access_user['role'] ?? ''), $role['slug']); ?>
                    >
                        <?php echo esc_html($role['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        <?php else : ?>
            <span class="access-users__role-label"><?php echo esc_html((string) ($access_user['roles_label'] ?? '')); ?></span>
        <?php endif; ?>
    </td>
    <td class="access-users__cell access-users__cell--admin" data-access-user-admin-cell>
        <?php if (!empty($access_user['is_admin'])) : ?>
            <span class="access-users__badge access-users__badge--admin"><?php esc_html_e('Admin', 'default'); ?></span>
        <?php else : ?>
            <span class="access-users__badge access-users__badge--muted"><?php esc_html_e('Membre', 'default'); ?></span>
        <?php endif; ?>
    </td>
    <?php if ($can_edit_users) : ?>
        <td class="access-users__cell access-users__cell--actions">
            <div class="access-users__actions">
                <span class="access-users__row-status" data-access-user-row-status hidden aria-live="polite"></span>
                <?php if (!empty($access_user['can_delete'])) : ?>
                    <button
                        type="button"
                        class="access-users__delete-btn crm-modal__btn crm-modal__btn--ghost crm-modal__btn--danger"
                        data-access-user-delete
                    >
                        <?php esc_html_e('Supprimer', 'default'); ?>
                    </button>
                <?php endif; ?>
            </div>
        </td>
    <?php endif; ?>
</tr>