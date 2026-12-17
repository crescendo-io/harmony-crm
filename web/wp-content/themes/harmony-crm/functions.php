<?php
define('THEME_DIR', get_template_directory() . '/');
define('THEME_URL', get_template_directory_uri() . '/');
define('HOME_URL', get_home_url());

define('AJAX_URL', admin_url('admin-ajax.php'));


require_once (__DIR__ . '/inc/datatypes.php');
require_once (__DIR__ . '/inc/configuration.php');
require_once (__DIR__ . '/inc/configuration_security.php');
require_once (__DIR__ . '/inc/methods.php');
require_once (__DIR__ . '/inc/ajax-methods.php');
require_once (__DIR__ . '/inc/login.php');
require_once (__DIR__ . '/inc/crm.php');
require_once (__DIR__ . '/inc/crm-dates.php');
require_once (__DIR__ . '/inc/crm-contacts.php');
require_once (__DIR__ . '/inc/crm-projects.php');
require_once (__DIR__ . '/inc/crm-contact-custom-fields.php');
require_once (__DIR__ . '/inc/crm-project-custom-fields.php');
require_once (__DIR__ . '/inc/crm-contact-mbox-import.php');
require_once (__DIR__ . '/inc/crm-contact-mbox-index.php');
require_once (__DIR__ . '/inc/crm-openai.php');
require_once (__DIR__ . '/inc/crm-assistant.php');
require_once (__DIR__ . '/inc/crm-organizations.php');
require_once (__DIR__ . '/inc/crm-organization-sync.php');
require_once (__DIR__ . '/inc/crm-agenda.php');
require_once (__DIR__ . '/inc/crm-tasks.php');
require_once (__DIR__ . '/inc/crm-access.php');
require_once (__DIR__ . '/inc/crm-roles.php');
require_once (__DIR__ . '/inc/crm-finances.php');
require_once (__DIR__ . '/inc/crm-dashboard.php');

require_once (__DIR__ . '/inc/vendors/vendor/autoload.php');


// --------------------------
// Scripts et style
// --------------------------
add_action('init', 'scripts_site');

function scripts_site(){

    if (!is_admin() && !is_login_page()) wp_deregister_script('jquery');

    if (!is_admin() || !is_user_logged_in()) {

         // Style
        wp_enqueue_style('style_principal', get_template_directory_uri() . '/assets/css/app.css', array(), filemtime(get_template_directory() . '/assets/css/app.css'));

        // Script
        $app_js_path = get_template_directory() . '/assets/js/app.js';
        $app_js_uri = get_template_directory_uri() . '/assets/js/app.js';
        if (!file_exists($app_js_path)) {
            $app_js_path = get_template_directory() . '/js/app.js';
            $app_js_uri = get_template_directory_uri() . '/js/app.js';
        }

        wp_enqueue_script('app', $app_js_uri, [], filemtime($app_js_path), true);


        // Script à injecter exemple :
        // if (is_front_page()) {
        //     wp_enqueue_script('home-js', get_template_directory_uri() . '/js/home.js', array('jquery'), '1.1.0', true);
        // }

       $dataToBePassed = array_merge([
            'wp_ajax_url' => AJAX_URL,
            'wp_theme_url' => THEME_URL,
            'wp_home_url' => HOME_URL,
            'exampleNonce' => wp_create_nonce('exampleNonce'),
            'harmony_contact_nonce' => wp_create_nonce('harmony_crm_contacts'),
            'current_user_id' => get_current_user_id(),
            'date_locale' => harmony_crm_date_locale_for_js(),
            'harmony_assistant_enabled' => function_exists('harmony_crm_assistant_is_available')
                && harmony_crm_assistant_is_available(),
        ], harmony_crm_get_access_mode_payload_for_client());
        wp_localize_script('app', 'ParamsData', $dataToBePassed);
    }
}

function redirect_404_to_home() {
    if (is_404()) {
        wp_redirect(home_url());
        exit;
    }
}
add_action('template_redirect', 'redirect_404_to_home');

function get_custom_thumb($id="", $size=""){
    $datas['url'] = '';
    $datas['alt'] = '';

    if($id){
        $imageURL = wp_get_attachment_image_src($id, $size);
        $attachement = get_post_meta($id, '_wp_attachment_image_alt', TRUE);

        if($imageURL){
            $datas['url'] = reset($imageURL);
            $datas['width'] = $imageURL[1];
            $datas['height'] = $imageURL[2];
        }
        if($attachement){
            $datas['alt'] = $attachement;
        }
    }

    return $datas;
}


function get_advanced_fields(){
    $datas['params']                                = get_sub_field('params');
    $datas['composant_background']                  = get_sub_field('composant_background');
    $datas['background_cut_enable']                 = get_sub_field('background_cut');
    $datas['background_cut_color']                  = get_sub_field('composant_background_cut');
    $datas['composant_background_cut_position']     = get_sub_field('composant_background_cut_position');
    $datas['composant_background_cut_purcent']      = get_sub_field('composant_background_cut_purcent');
    $datas['composant_marge']                       = get_sub_field('composant_marge');
    $datas['composant_white_mode']                  = get_sub_field('composant_white_mode');
    $datas['composant_class']                       = get_sub_field('composant_class');

    return $datas;
}

