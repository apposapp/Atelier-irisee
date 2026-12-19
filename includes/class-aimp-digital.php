<?php
/**
 * Digital patterns (PDF), for now only for the patterns of the Klaus collection.
 *
 * - On the pattern: a PDF price and the PDF itself (Price and stock card). The PDF is stored outside the media
 *   library in uploads/aimp-private/ (locked folder, random name). Only with both is the pattern also sold as a PDF.
 * - In the cart a PDF pattern has its own price, needs no shipping and uses no paper stock (cart item "aimp_format").
 * - My account → My digital patterns: the bought PDFs, to view and print on the page itself, never to download.
 *   The file only comes through admin-ajax.php?action=aimp_pdf for its owner, and the viewer (assets/js/pdf-viewer.js,
 *   Mozilla's PDF.js in assets/pdfjs/) draws every page with the customer's name and order number on it.
 *   Screenshots cannot be blocked on any website: the watermark makes a copied page traceable.
 *
 * @package AtelierIriseeMasterPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIMP_Digital {

	const META_PRICE = '_aimp_digital_price';
	const META_FILE  = '_aimp_pdf_file';

	/** The instructions PDF (optional, shown next to the pattern PDF). */
	const META_INSTRUCTIONS = '_aimp_pdf_instructions';

	/**
	 * The documents of a PDF pattern, in the order they are shown: meta key, upload field, remove box, paper size.
	 * The A4 pattern keeps the 4.0.0 names (a PDF stored then is the A4 pattern).
	 */
	const DOCS = array(
		'instructions' => array( '_aimp_pdf_instructions', 'aimp_pdf_instructions_upload', 'aimp_pdf_instructions_remove', '' ),
		'pattern'      => array( '_aimp_pdf_file', 'aimp_pdf_upload', 'aimp_pdf_remove', 'A4' ),
		'pattern_a2'   => array( '_aimp_pdf_pattern_a2', 'aimp_pdf_pattern_a2_upload', 'aimp_pdf_pattern_a2_remove', 'A2' ),
	);

	/** Cart item data: 'digital' for a PDF pattern. */
	const CART_KEY = 'aimp_format';

	/** Order item meta of a PDF pattern (hidden). */
	const ITEM_META = '_aimp_format';

	/** Folder in uploads, locked for the web. */
	const DIR = 'aimp-private';

	/** Largest PDF that can be uploaded (MB). */
	const MAX_MB = 60;

	/** The PDF.js build in assets/pdfjs (Mozilla, Apache 2.0). */
	const PDFJS_VERSION = '4.10.38';

	public static function init() {
		// The pattern screen.
		add_action( 'aimp_pattern_price_fields', array( __CLASS__, 'render_fields' ) );
		add_action( 'post_edit_form_tag', array( __CLASS__, 'form_tag' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_fields' ), 20 );
		add_action( 'admin_post_aimp_pdf_preview', array( __CLASS__, 'preview_page' ) );

		// The cart and the order.
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item', array( __CLASS__, 'prepare_item' ), 20 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'prepare_item' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_item' ), 20, 3 );
		add_filter( 'woocommerce_order_item_display_meta_key', array( __CLASS__, 'meta_label' ), 10, 2 );
		add_filter( 'woocommerce_order_item_quantity', array( __CLASS__, 'stock_quantity' ), 10, 3 );

		// My account.
		add_filter( 'aimp_account_tabs', array( __CLASS__, 'account_tab' ) );
		add_action( 'aimp_account_tab_digital', array( __CLASS__, 'render_tab' ) );
		add_action( 'wp_ajax_aimp_pdf', array( __CLASS__, 'serve' ) );
	}

	/* ------------------------------------------------------------------ the pattern */

	/**
	 * Whether a pattern can be sold as a PDF at all (the Klaus collection, for now).
	 *
	 * @param WC_Product|int $product Pattern.
	 * @return bool
	 */
	public static function supports( $product ) {
		return class_exists( 'AIMP_Klaus' ) && AIMP_Klaus::is_klaus( $product );
	}

	/**
	 * A stored PDF's full path, '' when there is none.
	 *
	 * @param WC_Product $product Pattern.
	 * @param string     $doc     'pattern' or 'instructions'.
	 * @return string
	 */
	private static function file_path( $product, $doc = 'pattern' ) {
		if ( ! isset( self::DOCS[ $doc ] ) ) {
			return '';
		}
		$name = (string) $product->get_meta( self::DOCS[ $doc ][0] );
		if ( '' === $name || basename( $name ) !== $name ) {
			return '';
		}
		$path = self::dir() . $name;
		return is_readable( $path ) ? $path : '';
	}

	/**
	 * The PDF price (without the paper price), or null when the pattern is not sold as a PDF: no PDF price, or no
	 * PDF, or not a pattern that can be.
	 *
	 * @param WC_Product|int|null $product Pattern (or one of its sizes).
	 * @return float|null
	 */
	public static function price( $product ) {
		$product = $product instanceof WC_Product ? $product : wc_get_product( $product );
		if ( $product && $product->get_parent_id() ) {
			$product = wc_get_product( $product->get_parent_id() );
		}
		if ( ! $product || ! self::supports( $product ) ) {
			return null;
		}
		$price = (float) $product->get_meta( self::META_PRICE );
		// Sold as a PDF with a PDF price and at least one pattern (A4 or A2).
		if ( $price <= 0 || ( '' === self::file_path( $product, 'pattern' ) && '' === self::file_path( $product, 'pattern_a2' ) ) ) {
			return null;
		}
		return $price;
	}

	/**
	 * The private folder (made and locked the first time).
	 *
	 * @return string With a trailing slash.
	 */
	private static function dir() {
		$upload = wp_upload_dir( null, false );
		$dir    = trailingslashit( $upload['basedir'] ) . self::DIR . '/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a fixed lock file.
			file_put_contents( $dir . '.htaccess', "# Atelier Irisee: digital patterns, never served directly.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" );
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an empty index.
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		}
		return $dir;
	}

	/**
	 * The product form can send files (the PDF).
	 *
	 * @param WP_Post $post Post.
	 */
	public static function form_tag( $post ) {
		if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	/**
	 * Price and stock card of a Klaus collection pattern: the PDF price and the PDF.
	 *
	 * @param WC_Product $product Pattern.
	 */
	public static function render_fields( $product ) {
		if ( ! $product instanceof WC_Product || ! self::supports( $product ) ) {
			return;
		}
		woocommerce_wp_text_input(
			array(
				'id'          => self::META_PRICE,
				/* translators: %s: currency symbol */
				'label'       => sprintf( __( 'PDF price (%s)', 'atelier-irisee-master-plugin' ), get_woocommerce_currency_symbol() ),
				'data_type'   => 'price',
				'value'       => wc_format_localized_price( (string) $product->get_meta( self::META_PRICE ) ),
				'description' => __( 'Optional. With a PDF price and a PDF, customers can choose paper or PDF. Empty: only paper.', 'atelier-irisee-master-plugin' ),
				'desc_tip'    => true,
			)
		);
		$any = false;
		foreach ( self::DOCS as $doc => $keys ) {
			$has = '' !== self::file_path( $product, $doc );
			$any = $any || $has;
			echo '<p class="form-field aimp-pdf-field"><label for="' . esc_attr( $keys[1] ) . '">' . esc_html( self::doc_label( $doc, true ) ) . '</label>';
			echo '<input type="file" id="' . esc_attr( $keys[1] ) . '" name="' . esc_attr( $keys[1] ) . '" accept="application/pdf,.pdf"> ';
			if ( $has ) {
				echo '<br><span class="description">' . esc_html__( 'A PDF is stored. Choosing a new file replaces it.', 'atelier-irisee-master-plugin' ) . '</span>';
				echo '<br><label class="aimp-pdf-remove"><input type="checkbox" name="' . esc_attr( $keys[2] ) . '" value="1"> ' . esc_html__( 'Remove the PDF', 'atelier-irisee-master-plugin' ) . '</label>';
			} elseif ( 'instructions' === $doc ) {
				echo '<br><span class="description">' . esc_html__( 'Optional. Shown next to the pattern PDF.', 'atelier-irisee-master-plugin' ) . '</span>';
			} elseif ( 'pattern_a2' === $doc ) {
				echo '<br><span class="description">' . esc_html__( 'Optional. The same pattern on A2 sheets, shown next to the A4 version.', 'atelier-irisee-master-plugin' ) . '</span>';
			}
			echo '</p>';
		}
		echo '<p class="form-field aimp-pdf-field"><span class="description">';
		if ( $any ) {
			$preview = wp_nonce_url( admin_url( 'admin-post.php?action=aimp_pdf_preview&product=' . $product->get_id() ), 'aimp_pdf_preview_' . $product->get_id() );
			echo '<a href="' . esc_url( $preview ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview the PDF viewer', 'atelier-irisee-master-plugin' ) . '</a><br>';
		}
		echo esc_html(
			sprintf(
				/* translators: %d: megabytes */
				__( 'At most %d MB. Customers can view and print it in their account, never download it. Every page shows their name and order number; screenshots cannot be blocked on any website, the watermark makes a copied page traceable.', 'atelier-irisee-master-plugin' ),
				self::MAX_MB
			)
		) . '</span></p>';
	}

	/**
	 * The name of a document: "Instructions" / "Pattern A4" / "Pattern A2" (customers), "… PDF" (admin).
	 *
	 * @param string $doc   'pattern' or 'instructions'.
	 * @param bool   $admin The upload field's label.
	 * @return string
	 */
	public static function doc_label( $doc, $admin = false ) {
		if ( 'instructions' === $doc ) {
			return $admin ? __( 'Instructions PDF', 'atelier-irisee-master-plugin' ) : __( 'Instructions', 'atelier-irisee-master-plugin' );
		}
		if ( 'pattern_a2' === $doc ) {
			return $admin ? __( 'Pattern PDF (A2)', 'atelier-irisee-master-plugin' ) : __( 'Pattern A2', 'atelier-irisee-master-plugin' );
		}
		return $admin ? __( 'Pattern PDF (A4)', 'atelier-irisee-master-plugin' ) : __( 'Pattern A4', 'atelier-irisee-master-plugin' );
	}

	/**
	 * Saves the PDF price and the PDFs (inside WooCommerce's product save, which checked its nonce).
	 *
	 * @param WC_Product $product Product.
	 */
	public static function save_fields( $product ) {
		if ( ! current_user_can( 'edit_products' ) || ! $product->is_type( 'variable' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by WooCommerce before this hook.
		if ( isset( $_POST[ self::META_PRICE ] ) ) {
			$price = wc_format_decimal( wc_clean( wp_unslash( $_POST[ self::META_PRICE ] ) ) );
			$product->update_meta_data( self::META_PRICE, '' !== $price && (float) $price > 0 ? $price : '' );
		}
		foreach ( self::DOCS as $doc => $keys ) {
			$old = (string) $product->get_meta( $keys[0] );
			if ( ! empty( $_POST[ $keys[2] ] ) && '' !== $old ) {
				self::delete_file( $old );
				$product->delete_meta_data( $keys[0] );
				$old = '';
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked below (size, PDF header).
			$file = isset( $_FILES[ $keys[1] ] ) && is_array( $_FILES[ $keys[1] ] ) ? $_FILES[ $keys[1] ] : null;
			if ( ! $file || empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
				continue;
			}
			if ( (int) $file['size'] > self::MAX_MB * MB_IN_BYTES || ! self::is_pdf( $file['tmp_name'] ) ) {
				WC_Admin_Meta_Boxes::add_error(
					sprintf(
						/* translators: 1: Instructions PDF or Pattern PDF, 2: megabytes */
						__( '%1$s was not saved: choose a PDF file of at most %2$d MB.', 'atelier-irisee-master-plugin' ),
						self::doc_label( $doc, true ),
						self::MAX_MB
					)
				);
				continue;
			}
			$name = $doc . '-' . $product->get_id() . '-' . wp_generate_password( 20, false, false ) . '.pdf';
			if ( ! @move_uploaded_file( $file['tmp_name'], self::dir() . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- reported below.
				WC_Admin_Meta_Boxes::add_error(
					sprintf(
						/* translators: %s: Instructions PDF or Pattern PDF */
						__( '%s could not be stored. Please try again.', 'atelier-irisee-master-plugin' ),
						self::doc_label( $doc, true )
					)
				);
				continue;
			}
			if ( '' !== $old ) {
				self::delete_file( $old );
			}
			$product->update_meta_data( $keys[0], $name );
		}
		// phpcs:enable
	}

	/**
	 * Whether a file starts like a PDF.
	 *
	 * @param string $path File.
	 * @return bool
	 */
	private static function is_pdf( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads the first bytes of a local upload.
		$head = (string) file_get_contents( $path, false, null, 0, 1024 );
		return false !== strpos( $head, '%PDF-' );
	}

	/**
	 * @param string $name File name in the private folder.
	 */
	private static function delete_file( $name ) {
		if ( '' !== $name && basename( $name ) === $name && file_exists( self::dir() . $name ) ) {
			wp_delete_file( self::dir() . $name );
		}
	}

	/* ------------------------------------------------------------------ cart and order */

	/**
	 * The pattern page's "Paper / PDF" choice (only offered when the pattern is sold as a PDF).
	 *
	 * @param array $data         Cart item data.
	 * @param int   $product_id   Product.
	 * @param int   $variation_id Size.
	 * @return array
	 */
	public static function cart_item_data( $data, $product_id, $variation_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the add-to-cart form's own check runs (AIMP_Product_Page).
		$format = isset( $_POST['aimp_format'] ) ? sanitize_key( wp_unslash( $_POST['aimp_format'] ) ) : '';
		if ( 'digital' === $format && empty( $data[ self::CART_KEY ] ) && ! empty( $_POST['aimp_add_pattern'] ) && null !== self::price( $product_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$data[ self::CART_KEY ] = 'digital';
		}
		return $data;
	}

	/**
	 * The PDF price of a cart line, null when it is not a PDF pattern (or no longer sold as one: then it is paper).
	 *
	 * @param array $item Cart item.
	 * @return float|null
	 */
	public static function cart_price( $item ) {
		if ( empty( $item[ self::CART_KEY ] ) || 'digital' !== $item[ self::CART_KEY ] || empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
			return null;
		}
		return self::price( $item['data'] );
	}

	/**
	 * A PDF pattern needs no shipping: the cart line's product is virtual.
	 *
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function prepare_item( $item ) {
		if ( null !== self::cart_price( $item ) ) {
			$item['data']->set_virtual( true );
			$item['quantity'] = 1;
		}
		return $item;
	}

	/**
	 * "Format: PDF pattern" under the line in the cart and the checkout.
	 *
	 * @param array $item_data Lines.
	 * @param array $item      Cart item.
	 * @return array
	 */
	public static function item_data( $item_data, $item ) {
		if ( null !== self::cart_price( $item ) ) {
			$item_data[] = array(
				'key'   => __( 'Format', 'atelier-irisee-master-plugin' ),
				'value' => self::format_text(),
			);
		}
		return $item_data;
	}

	private static function format_text() {
		return __( 'PDF pattern (view and print it under My account → My digital patterns)', 'atelier-irisee-master-plugin' );
	}

	/**
	 * The order line remembers that it is a PDF pattern.
	 *
	 * @param WC_Order_Item_Product $item   Order item.
	 * @param string                $key    Cart item key.
	 * @param array                 $values Cart item.
	 */
	public static function order_item( $item, $key, $values ) {
		if ( null === self::cart_price( $values ) ) {
			return;
		}
		$item->add_meta_data( self::ITEM_META, 'digital', true );
		$item->add_meta_data( 'aimp_format', self::format_text(), true );
	}

	public static function meta_label( $display_key, $meta ) {
		return 'aimp_format' === $meta->key ? __( 'Format', 'atelier-irisee-master-plugin' ) : $display_key;
	}

	/**
	 * A PDF pattern takes no paper pattern from the stock (WooCommerce lowers and raises stock with this amount).
	 *
	 * @param int|float             $qty   Amount.
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $item  Item.
	 * @return int|float
	 */
	public static function stock_quantity( $qty, $order, $item ) {
		return is_object( $item ) && method_exists( $item, 'get_meta' ) && 'digital' === $item->get_meta( self::ITEM_META ) ? 0 : $qty;
	}

	/* ------------------------------------------------------------------ my account */

	/**
	 * The customer's PDF patterns: paid orders (processing or completed), not refunded.
	 *
	 * @param int $user_id Customer.
	 * @return array[] [ item_id, order, item, name ]
	 */
	public static function owned( $user_id ) {
		static $cache = array();
		if ( ! $user_id ) {
			return array();
		}
		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}
		$list   = array();
		$orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => array( 'wc-processing', 'wc-completed' ),
				'limit'       => 200,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item_id => $item ) {
				if ( 'digital' !== $item->get_meta( self::ITEM_META ) ) {
					continue;
				}
				if ( abs( (float) $order->get_qty_refunded_for_item( $item_id ) ) >= (float) $item->get_quantity() ) {
					continue;
				}
				$list[] = array(
					'item_id' => (int) $item_id,
					'order'   => $order,
					'item'    => $item,
					'name'    => wp_strip_all_tags( $item->get_name() ),
				);
			}
		}
		$cache[ $user_id ] = $list;
		return $list;
	}

	/**
	 * My account gets the tab "My digital patterns" once the customer has one.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function account_tab( $tabs ) {
		if ( is_user_logged_in() && ( self::is_staff() || self::owned( get_current_user_id() ) ) ) {
			$tabs['digital'] = __( 'My digital patterns', 'atelier-irisee-master-plugin' );
		}
		return $tabs;
	}

	/**
	 * My account → My digital patterns.
	 */
	public static function render_tab() {
		$user  = wp_get_current_user();
		$owned = self::owned( $user->ID );
		echo '<h2 class="aimp-account-title">' . esc_html__( 'My digital patterns', 'atelier-irisee-master-plugin' ) . '</h2>';
		echo '<p class="aimp-account-intro">' . esc_html__( 'View and print your PDF patterns here. Print at 100% (actual size) and check the test square before you cut.', 'atelier-irisee-master-plugin' ) . '</p>';
		if ( $owned || ! self::is_staff() ) {
			self::render_owned( $user, $owned );
		}
		if ( self::is_staff() ) {
			self::render_staff( $user );
		}
		self::enqueue_viewer();
	}

	/**
	 * Shop staff (administrators, shop managers): may view every pattern's PDF without buying it.
	 *
	 * @return bool
	 */
	public static function is_staff() {
		return is_user_logged_in() && current_user_can( 'edit_products' );
	}

	/**
	 * Every Klaus collection pattern with a stored PDF, drafts too (to check a PDF before the pattern goes live).
	 *
	 * @return WC_Product[]
	 */
	private static function staff_list() {
		if ( ! class_exists( 'AIMP_Klaus' ) ) {
			return array();
		}
		$list = array();
		foreach ( AIMP_Klaus::products( 'variable', array( 'publish', 'draft', 'pending', 'private' ), 200 ) as $product ) {
			if ( self::docs( $product ) ) {
				$list[] = $product;
			}
		}
		return $list;
	}

	/**
	 * The documents a pattern has, in their order (instructions, pattern).
	 *
	 * @param WC_Product|null $product Pattern.
	 * @return string[]
	 */
	private static function docs( $product ) {
		$docs = array();
		if ( $product instanceof WC_Product ) {
			foreach ( array_keys( self::DOCS ) as $doc ) {
				if ( '' !== self::file_path( $product, $doc ) ) {
					$docs[] = $doc;
				}
			}
		}
		return $docs;
	}

	/**
	 * Per document of a pattern: its name with a View and a Print button.
	 *
	 * @param array      $args      item (order item) or product (staff, preview).
	 * @param string     $watermark Text on the pages.
	 * @param string     $name      Pattern name (the viewer's title).
	 * @param WC_Product $product   Pattern.
	 * @return string HTML.
	 */
	private static function doc_buttons( $args, $watermark, $name, $product ) {
		$html = '';
		foreach ( self::docs( $product ) as $doc ) {
			$attributes = self::viewer_attributes( $args + array( 'doc' => $doc ), $watermark, $name . ' · ' . self::doc_label( $doc ) );
			$html      .= sprintf(
				'<span class="aimp-digital-doc"><span class="aimp-digital-doc-name">%1$s</span><span class="aimp-digital-doc-buttons"><button type="button" class="aimp-button aimp-button--ghost" %2$s>%3$s</button><button type="button" class="aimp-button" %2$s data-print>%4$s</button></span></span>',
				esc_html( self::doc_label( $doc ) ),
				$attributes,
				esc_html__( 'View', 'atelier-irisee-master-plugin' ),
				esc_html__( 'Print', 'atelier-irisee-master-plugin' )
			);
		}
		return $html;
	}

	/**
	 * One pattern in a list: picture, name, a small line, the document buttons.
	 *
	 * @param WC_Product|null $product Pattern.
	 * @param string          $name    Name.
	 * @param string          $note    Small line.
	 * @param string          $buttons From doc_buttons().
	 */
	private static function list_row( $product, $name, $note, $buttons ) {
		$image = $product ? $product->get_image_id() : 0;
		printf(
			'<li class="aimp-digital-item">%1$s<span class="aimp-digital-name">%2$s<small>%3$s</small></span><span class="aimp-digital-actions">%4$s</span></li>',
			$image ? wp_get_attachment_image( $image, 'thumbnail', false, array( 'class' => 'aimp-digital-thumb' ) ) : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image HTML.
			esc_html( $name ),
			esc_html( $note ),
			$buttons // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in doc_buttons().
		);
	}

	/**
	 * Staff section: every pattern's PDFs, with a staff watermark.
	 *
	 * @param WP_User $user Staff member.
	 */
	private static function render_staff( $user ) {
		echo '<h3 class="aimp-account-subtitle">' . esc_html__( 'All digital patterns (shop staff)', 'atelier-irisee-master-plugin' ) . '</h3>';
		$list = self::staff_list();
		if ( ! $list ) {
			echo '<p class="aimp-account-intro">' . esc_html__( 'No pattern has a PDF yet. Upload one on the product: Price and stock → Pattern PDF.', 'atelier-irisee-master-plugin' ) . '</p>';
			return;
		}
		$watermark = sprintf(
			/* translators: %s: staff member's name */
			__( '%s · staff copy · for personal use only', 'atelier-irisee-master-plugin' ),
			$user->display_name
		);
		echo '<ul class="aimp-digital-list">';
		foreach ( $list as $product ) {
			$notes = array();
			if ( 'publish' !== $product->get_status() ) {
				$notes[] = __( 'Draft', 'atelier-irisee-master-plugin' );
			}
			if ( null === self::price( $product ) ) {
				$notes[] = __( 'Not for sale as PDF yet', 'atelier-irisee-master-plugin' );
			}
			$name = wp_strip_all_tags( $product->get_name() );
			self::list_row( $product, $name, implode( ' · ', $notes ), self::doc_buttons( array( 'product' => $product->get_id() ), $watermark, $name, $product ) );
		}
		echo '</ul>';
	}

	/**
	 * The customer's own bought PDFs.
	 *
	 * @param WP_User $user  Customer.
	 * @param array[] $owned From owned().
	 */
	private static function render_owned( $user, $owned ) {
		echo '<ul class="aimp-digital-list">';
		foreach ( $owned as $row ) {
			$product = wc_get_product( $row['item']->get_product_id() );
			$note    = sprintf(
				/* translators: 1: order number, 2: date */
				__( 'Order #%1$s, %2$s', 'atelier-irisee-master-plugin' ),
				$row['order']->get_order_number(),
				wc_format_datetime( $row['order']->get_date_created() )
			);
			self::list_row( $product, $row['name'], $note, self::doc_buttons( array( 'item' => $row['item_id'] ), self::watermark( $user, $row['order'] ), $row['name'], $product ) );
		}
		echo '</ul>';
	}

	/**
	 * The text on every page: the customer's name, the order number and the date of the order.
	 *
	 * @param WP_User  $user  Customer.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function watermark( $user, $order ) {
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$name = '' !== $name ? $name : $user->display_name;
		return sprintf(
			/* translators: 1: customer name, 2: order number, 3: date */
			__( '%1$s · order #%2$s · %3$s · for personal use only', 'atelier-irisee-master-plugin' ),
			$name,
			$order->get_order_number(),
			wc_format_datetime( $order->get_date_created() )
		);
	}

	/**
	 * The data attributes of a View / Print button.
	 *
	 * @param array  $args      item (order item) or product (staff, preview), and doc.
	 * @param string $watermark Text on the pages.
	 * @param string $title     The viewer's title.
	 * @return string
	 */
	private static function viewer_attributes( $args, $watermark, $title ) {
		$key = isset( $args['item'] ) ? 'item' : 'product';
		$id  = (int) $args[ $key ];
		$doc = isset( $args['doc'] ) && isset( self::DOCS[ $args['doc'] ] ) ? $args['doc'] : 'pattern';
		$url = add_query_arg(
			array(
				'action' => 'aimp_pdf',
				$key     => $id,
				'doc'    => $doc,
				'nonce'  => wp_create_nonce( 'aimp_pdf_' . $key . '_' . $id . '_' . $doc ),
			),
			admin_url( 'admin-ajax.php' )
		);
		return sprintf(
			'data-aimp-pdf="%1$s" data-watermark="%2$s" data-title="%3$s"%4$s',
			esc_url( $url ),
			esc_attr( $watermark ),
			esc_attr( $title ),
			'' !== self::DOCS[ $doc ][3] ? ' data-scale="1" data-paper="' . esc_attr( self::DOCS[ $doc ][3] ) . '"' : ''
		);
	}

	/**
	 * The viewer's script and styles, with PDF.js's place.
	 */
	public static function enqueue_viewer() {
		wp_enqueue_style( 'aimp-pdf-viewer', AIMP_PLUGIN_URL . 'assets/css/pdf-viewer.css', array(), AIMP_VERSION );
		wp_enqueue_script( 'aimp-pdf-viewer', AIMP_PLUGIN_URL . 'assets/js/pdf-viewer.js', array(), AIMP_VERSION, true );
		wp_localize_script(
			'aimp-pdf-viewer',
			'aimpPdfViewer',
			array(
				'lib'    => AIMP_PLUGIN_URL . 'assets/pdfjs/pdf.min.js?ver=' . self::PDFJS_VERSION,
				'worker' => AIMP_PLUGIN_URL . 'assets/pdfjs/pdf.worker.min.js?ver=' . self::PDFJS_VERSION,
				'fonts'  => AIMP_PLUGIN_URL . 'assets/pdfjs/standard_fonts/',
				'i18n'   => array(
					'loading' => __( 'Loading the pattern…', 'atelier-irisee-master-plugin' ),
					'print'   => __( 'Print', 'atelier-irisee-master-plugin' ),
					'close'   => __( 'Close', 'atelier-irisee-master-plugin' ),
					'preparing' => __( 'Preparing the pages for printing…', 'atelier-irisee-master-plugin' ),
					/* translators: 1: page number, 2: number of pages */
					'page'    => __( 'Page %1$d of %2$d', 'atelier-irisee-master-plugin' ),
					'error'   => __( 'The pattern could not be opened. Please reload the page and try again.', 'atelier-irisee-master-plugin' ),
					'tip'     => __( 'Print at 100% (actual size), not "fit to page".', 'atelier-irisee-master-plugin' ),
					'tipA2'   => __( 'Print at 100% (actual size) on A2 paper: choose A2 in the print window (a large-format printer or a print shop\'s computer).', 'atelier-irisee-master-plugin' ),
				),
			)
		);
	}

	/**
	 * admin-ajax.php?action=aimp_pdf: the PDF's bytes, only for its owner (an order item) or the shop's staff (a
	 * product, the preview), only to the viewer's script (it sends a header a normal link cannot), never cached.
	 */
	public static function serve() {
		nocache_headers();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked below per item.
		$item_id    = isset( $_GET['item'] ) ? absint( wp_unslash( $_GET['item'] ) ) : 0;
		$product_id = isset( $_GET['product'] ) ? absint( wp_unslash( $_GET['product'] ) ) : 0;
		$nonce      = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';
		$doc        = isset( $_GET['doc'] ) ? sanitize_key( wp_unslash( $_GET['doc'] ) ) : '';
		// phpcs:enable
		$viewer = isset( $_SERVER['HTTP_X_AIMP_VIEWER'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_X_AIMP_VIEWER'] ) ) : '';
		$deny   = function () {
			status_header( 403 );
			exit;
		};
		if ( '1' !== $viewer || ! is_user_logged_in() || ! isset( self::DOCS[ $doc ] ) ) {
			$deny();
		}
		$product = null;
		if ( $item_id ) {
			if ( ! wp_verify_nonce( $nonce, 'aimp_pdf_item_' . $item_id . '_' . $doc ) ) {
				$deny();
			}
			$owned = wp_list_pluck( self::owned( get_current_user_id() ), 'item', 'item_id' );
			if ( ! isset( $owned[ $item_id ] ) ) {
				$deny();
			}
			$product = wc_get_product( $owned[ $item_id ]->get_product_id() );
		} elseif ( $product_id ) {
			if ( ! wp_verify_nonce( $nonce, 'aimp_pdf_product_' . $product_id . '_' . $doc ) || ! current_user_can( 'edit_product', $product_id ) ) {
				$deny();
			}
			$product = wc_get_product( $product_id );
		}
		$path = $product ? self::file_path( $product, $doc ) : '';
		if ( '' === $path ) {
			status_header( 404 );
			exit;
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: inline' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Cache-Control: no-store, private' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams the private file.
		exit;
	}

	/**
	 * admin-post.php?action=aimp_pdf_preview&product=…: the viewer as a customer sees it, for the shop's staff.
	 */
	public static function preview_page() {
		$product_id = isset( $_GET['product'] ) ? absint( wp_unslash( $_GET['product'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.
		check_admin_referer( 'aimp_pdf_preview_' . $product_id );
		if ( ! current_user_can( 'edit_product', $product_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'atelier-irisee-master-plugin' ) );
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || ! self::docs( $product ) ) {
			wp_die( esc_html__( 'This pattern has no PDF.', 'atelier-irisee-master-plugin' ) );
		}
		self::enqueue_viewer();
		$watermark = sprintf(
			/* translators: %s: shop name */
			__( 'Preview · %s · for personal use only', 'atelier-irisee-master-plugin' ),
			get_bloginfo( 'name' )
		);
		?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( wp_strip_all_tags( $product->get_name() ) ); ?></title>
<?php wp_print_styles( array( 'aimp-pdf-viewer' ) ); ?>
<style>body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f6f1ea;color:#3d3428}.aimp-pdf-preview-head{padding:24px;max-width:760px;margin:0 auto}.aimp-pdf-preview-head .aimp-button{font:inherit;padding:10px 18px;border-radius:999px;border:1px solid #b08d57;background:#b08d57;color:#fff;cursor:pointer}.aimp-pdf-preview-head .aimp-button--ghost{background:#fff;color:#8a6a33}.aimp-pdf-preview-head .aimp-digital-actions{margin-top:16px}</style>
</head>
<body>
<div class="aimp-pdf-preview-head">
	<h1><?php echo esc_html( wp_strip_all_tags( $product->get_name() ) ); ?></h1>
	<p><?php esc_html_e( 'This is how customers see the PDF in My account → My digital patterns, with their own name and order number on every page.', 'atelier-irisee-master-plugin' ); ?></p>
	<div class="aimp-digital-actions">
		<?php echo self::doc_buttons( array( 'product' => $product_id ), $watermark, wp_strip_all_tags( $product->get_name() ), $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in doc_buttons(). ?>
	</div>
</div>
<?php wp_print_scripts( array( 'aimp-pdf-viewer' ) ); ?>
</body>
</html>
		<?php
		exit;
	}
}
