<?php

declare(strict_types=1);

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="manifest" href="<?php echo esc_url(get_template_directory_uri() . '/assets/favicon/site.webmanifest'); ?>" crossorigin="use-credentials">
    <meta name="theme-color" content="#f4f4f5">
    <?php wp_head(); ?>
</head>
<body <?php body_class('crm-app-page'); ?>>
<?php wp_body_open(); ?>

<div class="crm-app">
    <?php get_template_part('template-parts/crm/sidebar'); ?>
    <div class="crm-app__main">