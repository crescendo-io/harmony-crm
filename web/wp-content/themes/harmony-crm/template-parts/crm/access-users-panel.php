<?php

declare(strict_types=1);

$users = harmony_crm_get_crm_access_users();
$count = count($users);
$can_create_users = current_user_can('create_users') && harmony_crm_current_user_can_manage_access();
$can_edit_users = current_user_can('edit_users');
$assignable_roles = harmony_crm_get_crm_assignable_roles();
$default_role = 'author';
if (!harmony_crm_is_crm_assignable_role($default_role) && $assignable_roles !== []) {
    $default_role = $assignable_roles[0]['slug'];
}
?>
<section
    class="access-users"
    aria-labelledby="access-users-title"
    data-user-count="<?php echo esc_attr((string) $count); ?>"
    data-can-edit-users="<?php echo $can_edit_users ? '1' : '0'; ?>"
    data-assignable-roles="<?php echo esc_attr(wp_json_encode($assignable_roles)); ?>"
    data-count-zero="<?php echo esc_attr__('Aucun utilisateur', 'default'); ?>"
    data-count-one="<?php echo esc_attr__('1 utilisateur', 'default'); ?>"
    data-count-many="<?php echo esc_attr__('%d utilisateurs', 'default'); ?>"
>
    <header class="access-users__head" id="access-users-title">
        <div class="access-users__toolbar-card">
            <div class="access-users__summary">
                <p class="access-users__count" data-access-users-count-meta>
                    <?php
                    if ($count === 0) {
                        esc_html_e('Aucun utilisateur', 'default');
                    } elseif ($count === 1) {
                        esc_html_e('1 utilisateur', 'default');
                    } else {
                        printf(
                            esc_html__('%d utilisateurs', 'default'),
                            $count
                        );
                    }
                    ?>
                </p>
                <span class="access-users__chip">
                    <?php esc_html_e('Accès CRM', 'default'); ?>
                </span>
                <p class="access-users__hint">
                    <?php if ($can_edit_users) : ?>
                        <?php esc_html_e('Attribuez un rôle personnalisé à chaque personne. Édition en ligne.', 'default'); ?>
                    <?php else : ?>
                        <?php esc_html_e('Comptes autorisés sur le CRM selon leur rôle.', 'default'); ?>
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($can_create_users && $assignable_roles !== []) : ?>
                <button
                    type="button"
                    class="crm-modal__btn crm-modal__btn--primary access-users__add-btn"
                    data-access-user-create
                >
                    <?php esc_html_e('Ajouter une personne', 'default'); ?>
                </button>
            <?php endif; ?>
        </div>
        <p class="access-users__feedback" data-access-user-feedback hidden role="status"></p>
    </header>

    <p class="access-users__empty" data-access-users-empty <?php echo $count > 0 ? 'hidden' : ''; ?>>
        <?php esc_html_e('Aucun compte éligible pour le moment. Ajoutez une personne pour lui donner accès au CRM.', 'default'); ?>
    </p>

    <div class="access-users__panel" data-access-users-panel <?php echo $count === 0 ? 'hidden' : ''; ?>>
        <div class="access-users__table-wrap">
        <table class="access-users__table">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Membre', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Nom affiché', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('E-mail', 'default'); ?></th>
                    <th scope="col"><?php esc_html_e('Rôle', 'default'); ?></th>
                    <th scope="col" class="access-users__th--center"><?php esc_html_e('Statut', 'default'); ?></th>
                    <?php if ($can_edit_users) : ?>
                        <th scope="col" class="access-users__th--actions"><?php esc_html_e('Actions', 'default'); ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody data-access-users-tbody>
                <?php
                foreach ($users as $user) {
                    get_template_part('template-parts/crm/access-user-row', null, [
                        'user'              => $user,
                        'can_edit_users'    => $can_edit_users,
                        'assignable_roles'  => $assignable_roles,
                    ]);
                }
                ?>
            </tbody>
        </table>
        </div>
    </div>

    <?php if ($can_create_users && $assignable_roles !== []) : ?>
        <div class="crm-modal access-users__modal" data-access-user-modal hidden>
            <div class="crm-modal__backdrop" data-access-user-close tabindex="-1" aria-hidden="true"></div>
            <div
                class="crm-modal__dialog access-users__modal-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="access-user-modal-title"
            >
                <h2 class="crm-modal__title" id="access-user-modal-title">
                    <?php esc_html_e('Nouvelle personne', 'default'); ?>
                </h2>
                <form class="access-users__form" data-access-user-form>
                    <p class="crm-field">
                        <label class="crm-field__label" for="access-user-first-name">
                            <?php esc_html_e('Prénom', 'default'); ?>
                        </label>
                        <input
                            class="crm-field__input"
                            type="text"
                            id="access-user-first-name"
                            name="first_name"
                            autocomplete="given-name"
                        >
                    </p>
                    <p class="crm-field">
                        <label class="crm-field__label" for="access-user-last-name">
                            <?php esc_html_e('Nom', 'default'); ?>
                        </label>
                        <input
                            class="crm-field__input"
                            type="text"
                            id="access-user-last-name"
                            name="last_name"
                            autocomplete="family-name"
                        >
                    </p>
                    <p class="crm-field">
                        <label class="crm-field__label" for="access-user-display-name">
                            <?php esc_html_e('Nom affiché', 'default'); ?>
                            <span class="access-users__optional"><?php esc_html_e('(optionnel)', 'default'); ?></span>
                        </label>
                        <input
                            class="crm-field__input"
                            type="text"
                            id="access-user-display-name"
                            name="display_name"
                            autocomplete="name"
                        >
                    </p>
                    <p class="crm-field">
                        <label class="crm-field__label" for="access-user-email">
                            <?php esc_html_e('E-mail', 'default'); ?>
                        </label>
                        <input
                            class="crm-field__input"
                            type="email"
                            id="access-user-email"
                            name="email"
                            required
                            autocomplete="email"
                        >
                    </p>
                    <p class="crm-field">
                        <label class="crm-field__label" for="access-user-role">
                            <?php esc_html_e('Rôle', 'default'); ?>
                        </label>
                        <select class="crm-field__input" id="access-user-role" name="role" required>
                            <?php foreach ($assignable_roles as $role) : ?>
                                <option
                                    value="<?php echo esc_attr($role['slug']); ?>"
                                    <?php selected($default_role, $role['slug']); ?>
                                >
                                    <?php echo esc_html($role['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                    <p class="crm-field access-users__checkbox-field">
                        <label class="access-users__checkbox-label">
                            <input type="checkbox" name="send_notification" value="1" checked>
                            <?php esc_html_e('Envoyer un e-mail avec le lien pour définir le mot de passe', 'default'); ?>
                        </label>
                    </p>
                    <p class="access-users__error" data-access-user-error hidden role="alert"></p>
                    <div class="crm-modal__actions">
                        <button type="button" class="crm-modal__btn crm-modal__btn--ghost" data-access-user-close>
                            <?php esc_html_e('Annuler', 'default'); ?>
                        </button>
                        <button type="submit" class="crm-modal__btn crm-modal__btn--primary" data-access-user-submit>
                            <?php esc_html_e('Créer le compte', 'default'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</section>