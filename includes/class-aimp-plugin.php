<?php
/**
 * Bootstrap: loads the plugin classes once WooCommerce is available.
 *
 * @package AtelierIriseeMasterPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIMP_Plugin {

	public static function init() {
		// Translations come from AIMP_I18n (includes/languages/), not from .mo files.
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-settings.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-catalog.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-notions.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-product-fields.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-fabric-fields.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-notion-fields.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-cart.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-ajax.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-shortcode.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-favorites.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-shop.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-product-page.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-editor.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-site.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-header.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-footer.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-cart-page.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-coupons.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-checkout.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-postnl.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-search.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-stock-alerts.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-saved-kits.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-orders.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-emails.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-tracking.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-admin-menu.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-newsletter.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-newsletter-render.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-email-connect.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-refresh.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-product-workspace.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-trust.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-mosaic.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-clothing-icons.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-images.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-ai-looks.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-design.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-design-tech.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-design-inline.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-content-i18n.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-seo.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-bundle.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-consent.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-invoices.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-lost-orders.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-feed.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-sale.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-stats.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-boot.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-hero.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-kit-steps.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-spotlight.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-share.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-blocks.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-contact.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-home-blocks.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-instagram.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-about.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-page-header.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-blog.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-blog-builder.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-not-found.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-alt-texts.php';
		require_once AIMP_PLUGIN_DIR . 'includes/login/class-aimp-login.php';
		require_once AIMP_PLUGIN_DIR . 'includes/giftcards/class-aimp-giftcards.php';
		require_once AIMP_PLUGIN_DIR . 'includes/class-aimp-account.php';
		require_once AIMP_PLUGIN_DIR . 'includes/bandana/class-aimp-pdf.php';
		require_once AIMP_PLUGIN_DIR . 'includes/bandana/class-aimp-pdf-font.php';
		require_once AIMP_PLUGIN_DIR . 'includes/bandana/class-aimp-bandana.php';
		require_once AIMP_PLUGIN_DIR . 'includes/bandana/class-aimp-bandana-draw.php';
		require_once AIMP_PLUGIN_DIR . 'includes/bandana/class-aimp-bandana-docs.php';
		require_once AIMP_PLUGIN_DIR . 'includes/bandana/class-aimp-bandana-page.php';
		require_once AIMP_PLUGIN_DIR . 'includes/bandana/class-aimp-bandana-pictures.php';

		AIMP_Settings::init();
		AIMP_Notions::init();
		AIMP_Product_Fields::init();
		AIMP_Fabric_Fields::init();
		AIMP_Notion_Fields::init();
		AIMP_Cart::init();
		AIMP_Ajax::init();
		AIMP_Shortcode::init();
		AIMP_Favorites::init();
		AIMP_Shop::init();
		AIMP_Product_Page::init();
		AIMP_Editor::init();
		AIMP_Site::init();
		AIMP_Header::init();
		AIMP_Footer::init();
		AIMP_Cart_Page::init();
		AIMP_Coupons::init();
		AIMP_Checkout::init();
		AIMP_PostNL::init();
		AIMP_Search::init();
		AIMP_Stock_Alerts::init();
		AIMP_Saved_Kits::init();
		AIMP_Orders::init();
		AIMP_Emails::init();
		AIMP_Tracking::init();
		AIMP_Admin_Menu::init();
		AIMP_Newsletter::init();
		AIMP_Email_Connect::init();
		AIMP_Refresh::init();
		AIMP_Product_Workspace::init();
		AIMP_Trust::init();
		AIMP_Mosaic::init();
		AIMP_Clothing_Icons::init();
		AIMP_Images::init();
		AIMP_AI_Looks::init();
		AIMP_Design::init();
		AIMP_Design_Tech::init();
		AIMP_SEO::init();
		AIMP_Bundle::init();
		AIMP_Consent::init();
		AIMP_Invoices::init();
		AIMP_Lost_Orders::init();
		AIMP_Feed::init();
		AIMP_Sale::init();
		AIMP_Design_Inline::init();
		AIMP_Content_I18n::init();
		AIMP_Stats::init();
		AIMP_Boot::init();
		AIMP_Hero::init();
		AIMP_Kit_Steps::init();
		AIMP_Spotlight::init();
		AIMP_Share::init();
		AIMP_Contact::init();
		AIMP_Home_Blocks::init();
		AIMP_Instagram::init();
		AIMP_About::init();
		AIMP_Page_Header::init();
		AIMP_Blog::init();
		AIMP_Blog_Builder::init();
		AIMP_Not_Found::init();
		AIMP_Alt_Texts::init();
		AIMP_Login::init();
		AIMP_Giftcards::init();
		AIMP_Account::init();
		AIMP_Bandana::init();
	}

	public static function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Atelier Irisee Master Plugin requires WooCommerce to be installed and active.', 'atelier-irisee-master-plugin' ) . '</p></div>';
	}
}
