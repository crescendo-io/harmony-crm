<?php
/**
 * Template Name: Connexion
 */

declare(strict_types=1);

$default_redirect = harmony_crm_get_dashboard_page_url();
$redirect_to = isset($_GET['redirect_to'])
    ? esc_url_raw(wp_unslash((string) $_GET['redirect_to']))
    : $default_redirect;

$login_notice = '';
$login_notice_type = 'error';

if (isset($_GET['login'])) {
    if ($_GET['login'] === 'failed') {
        $login_notice = __('Identifiants incorrects. Vérifiez votre e-mail et votre mot de passe.', 'default');
    } elseif ($_GET['login'] === 'empty') {
        $login_notice = __('Veuillez renseigner votre e-mail et votre mot de passe.', 'default');
    }
}

if (isset($_GET['loggedout']) && $_GET['loggedout'] === 'true') {
    $login_notice = __('Vous êtes déconnecté.', 'default');
    $login_notice_type = 'success';
}

$login_visual_url = apply_filters(
    'harmony_crm_login_visual_url',
    get_template_directory_uri() . '/assets/img/bg/bg.jpg'
);

get_header('login');
?>

<main class="login" id="main">
    <div class="login__visual" aria-hidden="true">
        <img
            class="login__visual-image"
            src="<?php echo esc_url($login_visual_url); ?>"
            alt=""
            width="1200"
            height="1600"
            loading="eager"
            decoding="async"
        >
    </div>

    <section class="login__panel" aria-labelledby="login-heading">
        <div class="login__card">
            <a class="login__brand" href="<?php echo esc_url(home_url('/')); ?>">
                <span class="login__brand-mark" aria-hidden="true"></span>
                <span class="login__brand-name"><?php bloginfo('name'); ?></span>
            </a>

            <header class="login__header">
                <h1 class="login__title" id="login-heading"><?php esc_html_e('Bon retour', 'default'); ?></h1>
                <p class="login__subtitle"><?php esc_html_e('Connectez-vous pour accéder à votre espace.', 'default'); ?></p>
            </header>

            <?php if ($login_notice !== '') : ?>
                <div class="login__notice login__notice--<?php echo esc_attr($login_notice_type); ?>" role="alert">
                    <?php echo esc_html($login_notice); ?>
                </div>
            <?php endif; ?>

            <form class="login__form" action="<?php echo esc_url(site_url('wp-login.php', 'login_post')); ?>" method="post" novalidate>
                <div class="login__field">
                    <label class="login__label" for="user_login"><?php esc_html_e('Adresse e-mail', 'default'); ?></label>
                    <input
                        class="login__input"
                        type="text"
                        name="log"
                        id="user_login"
                        autocomplete="username"
                        required
                        placeholder="nom@entreprise.com"
                    >
                </div>

                <div class="login__field">
                    <label class="login__label" for="user_pass"><?php esc_html_e('Mot de passe', 'default'); ?></label>
                    <input
                        class="login__input"
                        type="password"
                        name="pwd"
                        id="user_pass"
                        autocomplete="current-password"
                        required
                        placeholder="••••••••"
                    >
                </div>

                <div class="login__row">
                    <label class="login__remember">
                        <input type="checkbox" name="rememberme" value="forever">
                        <span><?php esc_html_e('Se souvenir de moi', 'default'); ?></span>
                    </label>
                    <a class="login__link" href="<?php echo esc_url(wp_lostpassword_url()); ?>">
                        <?php esc_html_e('Mot de passe oublié ?', 'default'); ?>
                    </a>
                </div>

                <input type="hidden" name="redirect_to" value="<?php echo esc_url($redirect_to); ?>">
                <button class="login__submit" type="submit" name="wp-submit">
                    <?php esc_html_e('Se connecter', 'default'); ?>
                </button>
            </form>

            <p class="login__footer-note">
                <?php esc_html_e('Pas encore de compte ?', 'default'); ?>
                <a class="login__link" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Contactez l’administrateur', 'default'); ?></a>
            </p>
        </div>
    </section>
</main>

<?php
get_footer('login');