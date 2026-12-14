<?php

declare(strict_types=1);

$permission_defs = harmony_crm_get_permission_definitions();
$data_scope_defs = harmony_crm_get_data_scope_definitions();
$access_mode_defs = harmony_crm_get_access_mode_definitions();
$stored_roles = harmony_crm_get_stored_custom_roles();
?>
<section
    class="access-roles"
    aria-labelledby="access-roles-title"
    data-access-roles-panel
    data-permissions="<?php echo esc_attr(wp_json_encode($permission_defs)); ?>"
    data-data-scopes="<?php echo esc_attr(wp_json_encode($data_scope_defs)); ?>"
    data-access-modes="<?php echo esc_attr(wp_json_encode($access_mode_defs)); ?>"
>
    <header class="access-roles__head" id="access-roles-title">
        <div class="access-roles__toolbar-card">
            <div class="access-roles__summary">
                <h2 class="access-roles__title"><?php esc_html_e('Rôles personnalisés', 'default'); ?></h2>
                <p class="access-roles__hint">
                    <?php esc_html_e('Définissez ce que chaque rôle peut voir dans le menu du CRM.', 'default'); ?>
                </p>
            </div>
            <button
                type="button"
                class="crm-modal__btn crm-modal__btn--primary"
                data-access-role-create
            >
                <?php esc_html_e('Créer un rôle', 'default'); ?>
            </button>
        </div>
        <p class="access-roles__feedback" data-access-roles-feedback hidden role="status"></p>
    </header>

    <div class="access-roles__grid" data-access-roles-list>
        <?php if ($stored_roles === []) : ?>
            <p class="access-roles__empty" data-access-roles-empty>
                <?php esc_html_e('Aucun rôle personnalisé pour le moment.', 'default'); ?>
            </p>
        <?php else : ?>
            <?php foreach ($stored_roles as $role) : ?>
                <?php
                get_template_part('template-parts/crm/access-role-card', null, [
                    'role' => harmony_crm_role_to_json_row($role),
                ]);
                ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="crm-modal access-roles__modal" data-access-role-modal hidden>
        <div class="crm-modal__backdrop" data-access-role-close tabindex="-1" aria-hidden="true"></div>
        <div
            class="crm-modal__dialog access-roles__modal-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="access-role-modal-title"
        >
            <h2 class="crm-modal__title" id="access-role-modal-title" data-access-role-modal-title>
                <?php esc_html_e('Nouveau rôle', 'default'); ?>
            </h2>
            <form class="access-roles__form" data-access-role-form>
                <input type="hidden" name="role_slug" value="" data-access-role-slug-input>
                <p class="crm-field">
                    <label class="crm-field__label" for="access-role-name">
                        <?php esc_html_e('Nom du rôle', 'default'); ?>
                    </label>
                    <input
                        class="crm-field__input"
                        type="text"
                        id="access-role-name"
                        name="name"
                        required
                        autocomplete="off"
                    >
                </p>
                <p class="crm-field access-roles__scope-field">
                    <label class="crm-field__label" for="access-role-data-scope">
                        <?php esc_html_e('Périmètre des données', 'default'); ?>
                    </label>
                    <select class="crm-field__input" id="access-role-data-scope" name="data_scope" data-access-role-data-scope required>
                        <option value="self"><?php echo esc_html($data_scope_defs['self']); ?></option>
                        <option value="same_role"><?php echo esc_html($data_scope_defs['same_role']); ?></option>
                        <option value="all"><?php echo esc_html($data_scope_defs['all']); ?></option>
                    </select>
                </p>
                <p class="crm-field access-roles__scope-field">
                    <label class="crm-field__label" for="access-role-access-mode">
                        <?php esc_html_e('Droits sur les données', 'default'); ?>
                    </label>
                    <select class="crm-field__input" id="access-role-access-mode" name="access_mode" data-access-role-access-mode required>
                        <option value="read_write"><?php echo esc_html($access_mode_defs['read_write']); ?></option>
                        <option value="read_only"><?php echo esc_html($access_mode_defs['read_only']); ?></option>
                    </select>
                </p>
                <fieldset class="access-roles__permissions">
                    <legend class="access-roles__permissions-legend">
                        <?php esc_html_e('Pages visibles', 'default'); ?>
                    </legend>
                    <ul class="access-roles__permissions-list">
                        <?php foreach ($permission_defs as $perm_key => $perm_label) : ?>
                            <li>
                                <label class="access-roles__perm-label">
                                    <input
                                        type="checkbox"
                                        name="perm_<?php echo esc_attr($perm_key); ?>"
                                        value="1"
                                        data-access-role-perm="<?php echo esc_attr($perm_key); ?>"
                                    >
                                    <?php echo esc_html($perm_label); ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                        <li class="access-roles__perm-label--manage">
                            <label class="access-roles__perm-label">
                                <input
                                    type="checkbox"
                                    name="perm_manage_access"
                                    value="1"
                                    data-access-role-perm="manage_access"
                                >
                                <?php esc_html_e('Gérer les utilisateurs et les rôles', 'default'); ?>
                            </label>
                        </li>
                    </ul>
                </fieldset>
                <p class="access-roles__error" data-access-role-error hidden role="alert"></p>
                <div class="crm-modal__actions">
                    <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-access-role-close>
                        <?php esc_html_e('Annuler', 'default'); ?>
                    </button>
                    <button type="submit" class="crm-modal__btn crm-modal__btn--primary" data-access-role-submit>
                        <?php esc_html_e('Enregistrer', 'default'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</section>

<template data-access-role-card-template>
    <?php
    get_template_part('template-parts/crm/access-role-card', null, [
        'role' => [
            'slug'        => '',
            'name'        => '',
            'permissions' => [],
            'data_scope'  => 'self',
            'access_mode' => 'read_write',
            'is_system'   => false,
            'users_count' => 0,
        ],
        'is_template' => true,
    ]);
    ?>
</template>