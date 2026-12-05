<?php
/**
 * Header: brand and Instagram button. Opens the page wrapper and <main>. footer.php closes them.
 *
 * @package kim_flower
 */
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="min-h-screen bg-background text-foreground">
	<a class="screen-reader-text kf-skip-link" href="#main"><?php esc_html_e( 'Skip to content', 'kim-flower' ); ?></a>

	<header class="kf-site-header sticky top-0 z-10 border-b border-border bg-background/95 backdrop-blur">
		<div class="mx-auto flex h-14 max-w-[935px] items-center justify-between px-4">
			<a class="flex items-center gap-2 font-display text-2xl text-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php echo kf_icon( 'flower2', 'size-6' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
				<?php bloginfo( 'name' ); ?>
			</a>
			<div class="flex items-center gap-3">
				<a aria-label="<?php esc_attr_e( 'Message us on Instagram', 'kim-flower' ); ?>" class="text-foreground hover:text-primary" href="<?php echo esc_url( kf_profile_url() ); ?>" rel="noopener noreferrer" target="_blank">
					<?php echo kf_icon( 'message-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
				</a>
			</div>
		</div>
	</header>

	<main id="main" class="mx-auto max-w-[935px] px-4 pb-16">
