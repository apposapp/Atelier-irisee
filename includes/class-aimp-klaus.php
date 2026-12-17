<?php
/**
 * The Klaus collection: dog products, named after the shop's dog (the mascot). The name stays English in every
 * language.
 *
 * - The category "The Klaus collection" is made once, as a subcategory of Patterns, so a dog bandana pattern is a
 *   normal pattern (sizes, fabric needs, price, stock). Products → "Add a dog bandana pattern" opens one.
 * - The matching-bandana offer: next to a fabric or a kit (customizer, kit spotlight, cart, fabric page) a slim line
 *   offers the bandana pattern plus the fabric the chosen dog size needs, of the same fabric (assets/js/klaus.js).
 * - Settings → The Klaus collection: the offer on or off, which pattern it offers, the collection in the customizer.
 * - [atelier_irisee_klaus]: the home block with a picture of Klaus and a featured product (three layouts).
 *
 * @package AtelierIriseeMasterPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIMP_Klaus {

	/** The collection's name: English in every language. */
	const NAME = 'The Klaus collection';

	const SHORTCODE = 'atelier_irisee_klaus';

	/** Once the category has been made (or found): never again, also when the owner deletes it. */
	const SETUP_OPTION = 'aimp_klaus_setup';

	/** @var WC_Product|false|null The offer's pattern for this request (false: none). */
	private static $offer_pattern = null;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'setup_category' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ), 15 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'wc_ajax_aimp_klaus_offer', array( __CLASS__, 'ajax_offer' ) );
		add_action( 'wc_ajax_aimp_klaus_add', array( __CLASS__, 'ajax_add' ) );
	}

	/* ------------------------------------------------------------------ category and settings */

	/**
	 * The category's ID (Settings → Product categories), 0 when there is none.
	 *
	 * @return int
	 */
	public static function cat() {
		return AIMP_Settings::get( 'klaus_cat' );
	}

	/**
	 * The category and its subcategories.
	 *
	 * @return int[]
	 */
	public static function tree() {
		return AIMP_Catalog::category_tree( self::cat() );
	}

	/**
	 * Whether a product (or the parent of a size) is in the Klaus collection.
	 *
	 * @param WC_Product|int $product Product.
	 * @return bool
	 */
	public static function is_klaus( $product ) {
		$tree = self::tree();
		return $tree && AIMP_Catalog::in_categories( $product, $tree );
	}

	/**
	 * Whether the collection is a choice in the customizer (Settings → The Klaus collection).
	 *
	 * @return bool
	 */
	public static function in_configurator() {
		return (bool) AIMP_Settings::get( 'klaus_in_configurator' );
	}

	/**
	 * Makes the category "The Klaus collection" under Patterns, once, and stores it in the settings. Nothing happens
	 * while there is no Patterns category yet.
	 */
	public static function setup_category() {
		if ( get_option( self::SETUP_OPTION ) || self::cat() ) {
			return;
		}
		$parent = AIMP_Settings::get( 'pattern_cat' );
		if ( ! $parent || ! taxonomy_exists( 'product_cat' ) ) {
			return;
		}
		$term = get_term_by( 'slug', 'the-klaus-collection', 'product_cat' );
		if ( ! $term ) {
			$made = wp_insert_term(
				self::NAME,
				'product_cat',
				array(
					'slug'   => 'the-klaus-collection',
					'parent' => $parent,
				)
			);
			if ( is_wp_error( $made ) ) {
				update_option( self::SETUP_OPTION, 'failed', false );
				return;
			}
			$term_id = (int) $made['term_id'];
		} else {
			$term_id = (int) $term->term_id;
		}
		// Straight into the stored settings (the settings form's own check only runs when that form is saved).
		$settings              = (array) get_option( AIMP_Settings::OPTION, array() );
		$settings['klaus_cat'] = $term_id;
		update_option( AIMP_Settings::OPTION, $settings );
		update_option( self::SETUP_OPTION, (string) $term_id, false );
		if ( class_exists( 'AIMP_Shop' ) ) {
			AIMP_Shop::flush_cache();
		}
	}

	/**
	 * Settings → The Klaus collection (one more tab of the settings form).
	 */
	public static function register_settings() {
		add_settings_section(
			'aimp_klaus',
			self::NAME,
			array( __CLASS__, 'settings_intro' ),
			AIMP_Settings::PAGE
		);
		add_settings_field( 'aimp_klaus_offer', __( 'Matching dog bandana', 'atelier-irisee-master-plugin' ), array( __CLASS__, 'render_offer_fields' ), AIMP_Settings::PAGE, 'aimp_klaus' );
		add_settings_field( 'aimp_klaus_configurator', __( 'Customizer', 'atelier-irisee-master-plugin' ), array( __CLASS__, 'render_configurator_field' ), AIMP_Settings::PAGE, 'aimp_klaus' );
	}

	public static function settings_intro() {
		$cat = get_term( self::cat(), 'product_cat' );
		echo '<p>' . esc_html__( 'Dog products, named after Klaus. The category name stays English in every language.', 'atelier-irisee-master-plugin' ) . '</p>';
		if ( $cat && ! is_wp_error( $cat ) ) {
			echo '<p>' . wp_kses_post(
				sprintf(
					/* translators: 1: category name, 2: link "Add a dog bandana pattern" */
					__( 'Category: %1$s (Product categories tab). New dog bandana patterns: %2$s.', 'atelier-irisee-master-plugin' ),
					'<strong>' . esc_html( $cat->name ) . '</strong>',
					'<a href="' . esc_url( admin_url( 'post-new.php?post_type=product&aimp_new=dog_pattern' ) ) . '">' . esc_html__( 'Products → Add a dog bandana pattern', 'atelier-irisee-master-plugin' ) . '</a>'
				)
			) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Choose the category of the collection on the Product categories tab.', 'atelier-irisee-master-plugin' ) . '</p>';
		}
	}

	public static function render_offer_fields() {
		printf(
			'<p><label><input type="checkbox" name="%1$s[klaus_offer]" value="1"%2$s> %3$s</label></p><p class="description">%4$s</p>',
			esc_attr( AIMP_Settings::OPTION ),
			checked( (bool) AIMP_Settings::get( 'klaus_offer' ), true, false ),
			esc_html__( 'Offer a matching dog bandana next to fabrics and kits', 'atelier-irisee-master-plugin' ),
			esc_html__( 'In the customizer\'s summary, the kit spotlight, the cart and on fabric pages: the bandana pattern plus the fabric the chosen dog size needs, of the same fabric.', 'atelier-irisee-master-plugin' )
		);
		echo '<p><label for="aimp_klaus_offer_pattern">' . esc_html__( 'Pattern the offer adds', 'atelier-irisee-master-plugin' ) . '</label><br><select id="aimp_klaus_offer_pattern" name="' . esc_attr( AIMP_Settings::OPTION ) . '[klaus_offer_pattern]">';
		echo '<option value="0">' . esc_html__( 'The first published pattern of the collection', 'atelier-irisee-master-plugin' ) . '</option>';
		foreach ( self::products( 'variable', array( 'publish', 'draft', 'pending', 'private' ) ) as $product ) {
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $product->get_id(),
				selected( AIMP_Settings::get( 'klaus_offer_pattern' ), $product->get_id(), false ),
				esc_html( wp_strip_all_tags( $product->get_name() ) . ( 'publish' !== $product->get_status() ? ' (' . __( 'not published', 'atelier-irisee-master-plugin' ) . ')' : '' ) )
			);
		}
		echo '</select></p>';
		echo '<p class="description">' . esc_html__( 'The offer stays hidden while this pattern is not published, has no sizes in stock, or has no price.', 'atelier-irisee-master-plugin' ) . '</p>';
	}

	public static function render_configurator_field() {
		printf(
			'<p><label><input type="checkbox" name="%1$s[klaus_in_configurator]" value="1"%2$s> %3$s</label></p><p class="description">%4$s</p>',
			esc_attr( AIMP_Settings::OPTION ),
			checked( self::in_configurator(), true, false ),
			esc_html__( 'Show the Klaus collection in the customizer', 'atelier-irisee-master-plugin' ),
			esc_html__( 'Then a kit can be made with only a bandana (pattern and fabric). Off: the patterns are only sold on their own page and through the offer.', 'atelier-irisee-master-plugin' )
		);
	}

	/**
	 * The settings of this tab, for AIMP_Settings::sanitize().
	 *
	 * @param array $input Posted settings.
	 * @return array
	 */
	public static function sanitize( $input ) {
		return array(
			'klaus_offer'           => empty( $input['klaus_offer'] ) ? 0 : 1,
			'klaus_in_configurator' => empty( $input['klaus_in_configurator'] ) ? 0 : 1,
			'klaus_offer_pattern'   => isset( $input['klaus_offer_pattern'] ) ? absint( $input['klaus_offer_pattern'] ) : 0,
		);
	}

	/**
	 * Products of the collection, newest first.
	 *
	 * @param string   $type     Product type ('' = any).
	 * @param string[] $statuses Statuses.
	 * @param int      $limit    At most.
	 * @return WC_Product[]
	 */
	public static function products( $type = '', $statuses = array( 'publish' ), $limit = 100 ) {
		if ( ! self::cat() ) {
			return array();
		}
		$args = array(
			'status'   => $statuses,
			'limit'    => $limit,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'category' => array_values(
				array_filter(
					array_map(
						function ( $id ) {
							$term = get_term( $id, 'product_cat' );
							return $term && ! is_wp_error( $term ) ? $term->slug : '';
						},
						self::tree()
					)
				)
			),
		);
		if ( '' !== $type ) {
			$args['type'] = $type;
		}
		if ( ! $args['category'] ) {
			return array();
		}
		return array_values( array_filter( wc_get_products( $args ) ) );
	}

	/* ------------------------------------------------------------------ the offer */

	/**
	 * The pattern the offer adds: the chosen one, else the first published pattern of the collection. Null when the
	 * offer is switched off or there is no such pattern.
	 *
	 * @return WC_Product|null
	 */
	public static function offer_pattern() {
		if ( null === self::$offer_pattern ) {
			self::$offer_pattern = false;
			if ( AIMP_Settings::get( 'klaus_offer' ) && self::cat() ) {
				$chosen = AIMP_Settings::get( 'klaus_offer_pattern' );
				$list   = $chosen ? array( wc_get_product( $chosen ) ) : self::products( 'variable' );
				foreach ( $list as $product ) {
					if ( $product && self::is_klaus( $product ) && AIMP_Catalog::get_pattern( $product->get_id() ) ) {
						self::$offer_pattern = $product;
						break;
					}
				}
			}
		}
		return self::$offer_pattern ? self::$offer_pattern : null;
	}

	/**
	 * Whether a product is a fabric the offer can go with (a fabric of the shop, for sale).
	 *
	 * @param WC_Product|null $fabric Product.
	 * @return bool
	 */
	public static function is_fabric( $fabric ) {
		return $fabric instanceof WC_Product && $fabric->is_type( 'simple' ) && 'publish' === $fabric->get_status() && $fabric->is_purchasable()
			&& AIMP_Catalog::in_categories( $fabric, AIMP_Catalog::category_tree( AIMP_Settings::get( 'fabric_cat' ) ) );
	}

	/**
	 * What the offer shows for one fabric: the dog sizes with the fabric they need and the price (pattern + fabric),
	 * and the PDF price when the pattern is also sold as a PDF. Null when there is nothing to offer.
	 *
	 * @param int $fabric_id Fabric.
	 * @param int $kit       The kit's pattern (or size): no offer with a kit that is itself a bandana.
	 * @return array|null
	 */
	public static function offer_data( $fabric_id, $kit = 0 ) {
		$pattern = self::offer_pattern();
		$fabric  = wc_get_product( absint( $fabric_id ) );
		if ( ! $pattern || ! self::is_fabric( $fabric ) || self::is_klaus( $fabric ) || ( $kit && self::is_klaus( absint( $kit ) ) ) ) {
			return null;
		}
		$unit  = (float) wc_get_price_to_display( $fabric );
		$sizes = array();
		foreach ( $pattern->get_children() as $child_id ) {
			$req = AIMP_Catalog::get_requirements( $child_id, $fabric );
			if ( ! $req || ! $req['variation']->is_purchasable() || ! $req['variation']->is_in_stock() ) {
				continue;
			}
			$units = (int) $req['fabric_units'];
			// Enough fabric for the bandana, keeping the shop's margin in stock.
			if ( $units > 0 && ! AIMP_Catalog::fabric_stock_ok( $fabric, $units ) ) {
				continue;
			}
			$paper   = (float) wc_get_price_to_display( $req['variation'] );
			$sizes[] = array(
				'id'      => (int) $child_id,
				'label'   => (string) $req['size'],
				'units'   => $units,
				'cm'      => $units * AIMP_Catalog::FABRIC_UNIT_CM,
				'pattern' => $paper,
				'fabric'  => round( $unit * $units, 2 ),
			);
		}
		if ( ! $sizes ) {
			return null;
		}
		$digital = class_exists( 'AIMP_Digital' ) ? AIMP_Digital::price( $pattern ) : null;
		$image   = $pattern->get_image_id();
		return array(
			'pattern' => array(
				'id'    => $pattern->get_id(),
				'name'  => wp_strip_all_tags( $pattern->get_name() ),
				'url'   => $pattern->get_permalink(),
				'image' => $image ? (string) wp_get_attachment_image_url( $image, 'thumbnail' ) : '',
			),
			'fabric'  => array(
				'id'   => $fabric->get_id(),
				'name' => wp_strip_all_tags( $fabric->get_name() ),
			),
			'sizes'   => $sizes,
			'digital' => null === $digital ? null : (float) $digital,
		);
	}

	/**
	 * ?wc-ajax=aimp_klaus_offer: the offer for one fabric (public catalog data, works on cached pages).
	 */
	public static function ajax_offer() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only catalog data.
		$fabric = isset( $_POST['fabric'] ) ? absint( wp_unslash( $_POST['fabric'] ) ) : 0;
		$kit    = isset( $_POST['pattern'] ) ? absint( wp_unslash( $_POST['pattern'] ) ) : 0;
		// phpcs:enable
		$data   = self::offer_data( $fabric, $kit );
		if ( ! $data ) {
			wp_send_json_error( array( 'errors' => array() ) );
		}
		wp_send_json_success( $data );
	}

	/**
	 * ?wc-ajax=aimp_klaus_add: the bandana (pattern and fabric) into the cart, on its own or into a kit already in the
	 * cart (group). Protected with the customizer's nonce.
	 */
	public static function ajax_add() {
		if ( ! check_ajax_referer( AIMP_Ajax::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'errors' => array( __( 'Your session has expired. Please reload the page and try again.', 'atelier-irisee-master-plugin' ) ) ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$fabric    = isset( $_POST['fabric'] ) ? absint( wp_unslash( $_POST['fabric'] ) ) : 0;
		$variation = isset( $_POST['variation'] ) ? absint( wp_unslash( $_POST['variation'] ) ) : 0;
		$format    = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'paper';
		$group     = isset( $_POST['group'] ) ? sanitize_text_field( wp_unslash( $_POST['group'] ) ) : '';
		// phpcs:enable
		$result = AIMP_Cart::add_bandana( $fabric, $variation, $format, $group );
		$wc     = array_map(
			function ( $notice ) {
				return wp_strip_all_tags( is_array( $notice ) ? $notice['notice'] : $notice );
			},
			wc_get_notices( 'error' )
		);
		wc_clear_notices();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'errors' => array_values( array_unique( array_merge( $result->get_error_messages(), $wc ) ) ) ) );
		}
		wp_send_json_success(
			array(
				'message'    => __( 'The dog bandana has been added to your cart.', 'atelier-irisee-master-plugin' ),
				'cart_url'   => wc_get_cart_url(),
				'cart_count' => WC()->cart->get_cart_contents_count(),
			)
		);
	}

	/**
	 * The place of the offer in a page; assets/js/klaus.js fills it (nothing shows when there is no offer).
	 *
	 * @param array $args fabric, mode (attach: sent along with the kit / add: adds by itself), discount (%), group.
	 * @return string
	 */
	public static function slot( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'fabric'   => 0,
				'mode'     => 'add',
				'discount' => 0,
				'group'    => '',
			)
		);
		if ( ! self::offer_pattern() || ( $args['fabric'] && ! self::is_fabric( wc_get_product( $args['fabric'] ) ) ) ) {
			return '';
		}
		self::enqueue();
		return sprintf(
			'<div class="aimp-klaus-offer" data-aimp-klaus data-mode="%1$s" data-fabric="%2$d" data-discount="%3$d" data-group="%4$s" hidden></div>',
			esc_attr( 'attach' === $args['mode'] ? 'attach' : 'add' ),
			(int) $args['fabric'],
			max( 0, min( 90, (int) $args['discount'] ) ),
			esc_attr( $args['group'] )
		);
	}

	/**
	 * The offer's settings for the page's scripts (the customizer asks for this to show the offer in its summary).
	 *
	 * @return array|null Null when the offer is off.
	 */
	public static function script_config() {
		if ( ! self::offer_pattern() ) {
			return null;
		}
		$photo = (int) AIMP_Blocks::design( 'home-klaus', 'kl_img', 0 );
		return array(
			'endpoint' => WC_AJAX::get_endpoint( '%%endpoint%%' ),
			'nonce'    => wp_create_nonce( AIMP_Ajax::NONCE ),
			'lang'     => AIMP_I18n::current(),
			'photo'    => $photo ? (string) wp_get_attachment_image_url( $photo, 'thumbnail' ) : '',
			'currency' => array(
				'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'position' => get_option( 'woocommerce_currency_pos', 'left' ),
				'decimals' => wc_get_price_decimals(),
				'decimal'  => wc_get_price_decimal_separator(),
				'thousand' => wc_get_price_thousand_separator(),
			),
			'i18n'     => array(
				'question' => __( 'Matching bandana for your dog?', 'atelier-irisee-master-plugin' ),
				'plus'     => __( '+ %s', 'atelier-irisee-master-plugin' ),
				'add'      => __( 'Add', 'atelier-irisee-master-plugin' ),
				'dogSize'  => __( 'Size of your dog', 'atelier-irisee-master-plugin' ),
				/* translators: 1: pattern name, 2: length of fabric (e.g. 40 cm) */
				'contents' => __( '%1$s + %2$s of this fabric', 'atelier-irisee-master-plugin' ),
				'cm'       => __( '%s cm', 'atelier-irisee-master-plugin' ),
				'paper'    => __( 'Paper pattern', 'atelier-irisee-master-plugin' ),
				'pdf'      => __( 'PDF pattern', 'atelier-irisee-master-plugin' ),
				'pdfNote'  => __( 'View and print it in your account; not downloadable.', 'atelier-irisee-master-plugin' ),
				'addOrder' => __( 'Add to my order', 'atelier-irisee-master-plugin' ),
				'addKit'   => __( 'Add to my kit', 'atelier-irisee-master-plugin' ),
				'noThanks' => __( 'No thanks', 'atelier-irisee-master-plugin' ),
				'adding'   => __( 'Adding…', 'atelier-irisee-master-plugin' ),
				/* translators: %s: dog size */
				'willAdd'  => __( 'A matching dog bandana (size %s) will be added with your kit.', 'atelier-irisee-master-plugin' ),
				'undo'     => __( 'Undo', 'atelier-irisee-master-plugin' ),
				'added'    => __( 'The dog bandana has been added to your cart.', 'atelier-irisee-master-plugin' ),
				'error'    => __( 'Something went wrong. Please try again.', 'atelier-irisee-master-plugin' ),
				'viewCart' => __( 'View cart', 'atelier-irisee-master-plugin' ),
			),
		);
	}

	public static function register_assets() {
		wp_register_style( 'aimp-klaus', AIMP_PLUGIN_URL . 'assets/css/klaus.css', array(), AIMP_VERSION );
		wp_register_script( 'aimp-klaus', AIMP_PLUGIN_URL . 'assets/js/klaus.js', array(), AIMP_VERSION, true );
		if ( AIMP_Blocks::page_has( array( self::SHORTCODE ) ) ) {
			wp_enqueue_style( 'aimp-klaus' );
		}
	}

	/** @var bool The script's settings are printed once. */
	private static $configured = false;

	/**
	 * The offer's styles and script (with its settings), for any page that shows it.
	 */
	public static function enqueue() {
		if ( ! wp_script_is( 'aimp-klaus', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'aimp-klaus' );
		wp_enqueue_script( 'aimp-klaus' );
		if ( ! self::$configured ) {
			$config = self::script_config();
			if ( $config ) {
				self::$configured = true;
				wp_localize_script( 'aimp-klaus', 'aimpKlausConfig', $config );
			}
		}
	}

	/* ------------------------------------------------------------------ the home block */

	/**
	 * The products the block can feature (Design studio dropdown): id => name.
	 *
	 * @return array
	 */
	public static function product_choices() {
		$choices = array( '' => __( 'The newest product of the collection (standard)', 'atelier-irisee-master-plugin' ) );
		foreach ( self::products() as $product ) {
			$choices[ (string) $product->get_id() ] = wp_strip_all_tags( $product->get_name() );
		}
		return $choices;
	}

	/**
	 * [atelier_irisee_klaus]: the title, a picture of Klaus and the featured product. Three layouts (Design studio):
	 * split (standard), banner with the card on top, round Klaus with a speech bubble. Empty without a product.
	 *
	 * @return string
	 */
	public static function home_block() {
		$part    = 'home-klaus';
		$chosen  = (int) AIMP_Blocks::design( $part, 'kl_product', 0 );
		$product = $chosen ? wc_get_product( $chosen ) : null;
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_visible() ) {
			$list    = self::products();
			$product = $list ? $list[0] : null;
		}
		if ( ! $product ) {
			return '';
		}
		if ( ! wp_style_is( 'aimp-klaus', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'aimp-klaus' );

		$layout = (string) AIMP_Blocks::design( $part, 'kl_layout', '' );
		$layout = in_array( $layout, array( 'banner', 'bubble' ), true ) ? $layout : 'split';
		$photo  = (int) AIMP_Blocks::design( $part, 'kl_img', 0 );
		$fx     = (int) AIMP_Blocks::design( $part, 'kl_fx', -1 );
		$fy     = (int) AIMP_Blocks::design( $part, 'kl_fy', -1 );
		$title  = AIMP_Blocks::text( 'kl_title' );
		$text   = AIMP_Blocks::text( 'kl_text' );
		$bubble = AIMP_Blocks::text( 'kl_bubble' );
		$button = AIMP_Blocks::text( 'kl_button' );

		$picture = '';
		if ( $photo ) {
			$picture = wp_get_attachment_image(
				$photo,
				'banner' === $layout ? 'full' : 'large',
				false,
				array(
					'class'   => 'aimp-klaus-photo',
					'loading' => 'lazy',
					'alt'     => trim( (string) get_post_meta( $photo, '_wp_attachment_image_alt', true ) ) ? (string) get_post_meta( $photo, '_wp_attachment_image_alt', true ) : 'Klaus',
				)
			);
			if ( $fx >= 0 || $fy >= 0 ) {
				$picture = preg_replace( '/^<img /', '<img style="object-position:' . ( $fx >= 0 ? $fx : 50 ) . '% ' . ( $fy >= 0 ? $fy : 50 ) . '%" ', $picture );
			}
		}

		$card  = AIMP_Catalog::card( $product );
		$price = $card['price_html'];
		if ( class_exists( 'AIMP_Digital' ) && null !== AIMP_Digital::price( $product ) ) {
			$price .= '<span class="aimp-klaus-pdf">' . esc_html(
				sprintf(
					/* translators: %s: price of the PDF pattern */
					__( 'PDF pattern: %s', 'atelier-irisee-master-plugin' ),
					wp_strip_all_tags( wc_price( (float) wc_get_price_to_display( $product, array( 'price' => AIMP_Digital::price( $product ) ) ) ) )
				)
			) . '</span>';
		}
		$product_html = '<a class="aimp-klaus-card" href="' . esc_url( $card['permalink'] ) . '">' .
			'<span class="aimp-klaus-card-image"><img src="' . esc_url( $card['image'] ) . '" alt="' . esc_attr( '' !== $card['image_alt'] ? $card['image_alt'] : $card['name'] ) . '" loading="lazy"></span>' .
			'<span class="aimp-klaus-card-body"><span class="aimp-klaus-card-name">' . esc_html( $card['name'] ) . '</span>' .
			'<span class="aimp-klaus-card-price">' . wp_kses_post( $price ) . '</span>' .
			( '' !== $button ? '<span class="aimp-block-button aimp-klaus-card-button">' . esc_html( $button ) . '</span>' : '' ) .
			'</span></a>';

		$head = '<h2 class="aimp-block-title aimp-klaus-title"><span>' . esc_html( $title ) . '</span></h2>' .
			( '' !== $text ? '<p class="aimp-klaus-text">' . esc_html( $text ) . '</p>' : '' );

		$html = '<section class="aimp-home-block aimp-home-klaus is-' . esc_attr( $layout ) . ( $photo ? '' : ' has-no-picture' ) . '">';
		if ( 'banner' === $layout ) {
			$html .= '<div class="aimp-klaus-banner">' . ( $picture ? '<div class="aimp-klaus-banner-media">' . $picture . '</div>' : '' ) .
				'<div class="aimp-klaus-banner-head">' . $head . '</div>' .
				'<div class="aimp-klaus-banner-card">' . $product_html . '</div></div>';
		} elseif ( 'bubble' === $layout ) {
			$html .= $head . '<div class="aimp-klaus-bubble-row">' .
				( $picture ? '<div class="aimp-klaus-round">' . $picture . '</div>' : '' ) .
				'<div class="aimp-klaus-bubble-side">' . ( '' !== $bubble ? '<p class="aimp-klaus-bubble">' . esc_html( $bubble ) . '</p>' : '' ) . $product_html . '</div></div>';
		} else {
			$html .= $head . '<div class="aimp-klaus-split">' .
				( $picture ? '<div class="aimp-klaus-split-media">' . $picture . '</div>' : '' ) .
				'<div class="aimp-klaus-split-card">' . $product_html . '</div></div>';
		}
		return $html . '</section>';
	}
}
