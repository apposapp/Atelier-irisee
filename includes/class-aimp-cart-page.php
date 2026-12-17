<?php
/**
 * Cart page: [atelier_irisee_cart].
 *
 * Configurator sets are shown as one product (thumbnails, names and prices of the items, the set total;
 * the amounts stay locked). Other products work as usual. Updating, coupons and removing go through
 * WooCommerce's own cart handling; the totals (with the gift card field, shipping and checkout button)
 * are WooCommerce's cart totals.
 *
 * @package AtelierIriseeMasterPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIMP_Cart_Page {

	const TAG = 'atelier_irisee_cart';

	/** Order of the items inside a set. */
	const ROLE_ORDER = array( 'pattern', 'fabric', 'lining', 'zip_divisible', 'zip_invisible', 'zip_non_divisible', 'zip_double_divisible', 'zip', 'button', 'button_2', 'button_3', 'jeans_button', 'snap', 'elastic', 'bias', 'ribbon', 'cord', 'interfacing', 'bandana_pattern', 'bandana_fabric' );

	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		// Before WooCommerce updates the cart (wp_loaded, 20): lengths in cm become units of 10 cm.
		add_action( 'wp_loaded', array( __CLASS__, 'lengths_to_quantities' ), 19 );
		// After WooCommerce removed a discount code (?remove_coupon=…): a message and a clean address.
		add_action( 'wp_loaded', array( __CLASS__, 'after_remove_coupon' ), 25 );
		// Free shipping (from the threshold) says so, instead of only the method's name.
		add_filter( 'woocommerce_cart_shipping_method_full_label', array( __CLASS__, 'free_shipping_label' ), 20, 2 );
	}

	/**
	 * "PostNL: Gratis" when the shipping costs nothing (WooCommerce then shows only the name). Local pickup is left
	 * as it is.
	 *
	 * @param string           $label  Label HTML.
	 * @param WC_Shipping_Rate $method Rate.
	 * @return string
	 */
	public static function free_shipping_label( $label, $method ) {
		if ( ! $method instanceof WC_Shipping_Rate || 'local_pickup' === $method->get_method_id() || 'pickup_location' === $method->get_method_id() ) {
			return $label;
		}
		if ( (float) $method->get_cost() > 0 || false !== strpos( $label, 'amount' ) ) {
			return $label;
		}
		return $label . ': <strong class="aimp-shipping-free">' . esc_html__( 'Free', 'atelier-irisee-master-plugin' ) . '</strong>';
	}

	public static function after_remove_coupon() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce already handled the removal; this only adds a message.
		if ( ! isset( $_GET['remove_coupon'] ) || wp_doing_ajax() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		wc_add_notice( __( 'The discount code has been removed.', 'atelier-irisee-master-plugin' ) );
		wp_safe_redirect( remove_query_arg( 'remove_coupon' ) );
		exit;
	}

	public static function register_assets() {
		wp_register_style( 'aimp-cart', AIMP_PLUGIN_URL . 'assets/css/cart.css', array( 'aimp-configurator', 'aimp-product' ), AIMP_VERSION );
		wp_register_script( 'aimp-cart', AIMP_PLUGIN_URL . 'assets/js/cart.js', array(), AIMP_VERSION, true );
		$post = get_post();
		if ( is_singular() && $post && has_shortcode( $post->post_content, self::TAG ) ) {
			wp_enqueue_style( 'aimp-cart' );
		}
	}

	/**
	 * Fabric, ribbon and bias tape are changed in cm on the cart page; WooCommerce counts units of 10 cm.
	 */
	public static function lengths_to_quantities() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the cart nonce when it updates the cart.
		if ( empty( $_POST['aimp_cart_cm'] ) || ! is_array( $_POST['aimp_cart_cm'] ) ) {
			return;
		}
		foreach ( wp_unslash( $_POST['aimp_cart_cm'] ) as $key => $cm ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast below.
			$key = sanitize_key( $key );
			$cm  = (float) $cm;
			// 0 cm removes the product, as a quantity of 0 does in WooCommerce.
			$_POST['cart'][ $key ]['qty'] = $cm > 0 ? (int) ceil( $cm / AIMP_Catalog::FABRIC_UNIT_CM ) : 0;
		}
		$_REQUEST['cart'] = $_POST['cart'];
		// phpcs:enable
	}

	/* ------------------------------------------------------------------
	 * Cart contents
	 * ------------------------------------------------------------------ */

	/**
	 * Price of a cart line as WooCommerce shows it (with or without VAT, per the shop setting).
	 *
	 * @param array $item Cart item.
	 * @return float
	 */
	private static function line_total( $item ) {
		$total = (float) $item['line_subtotal'];
		if ( WC()->cart->display_prices_including_tax() ) {
			$total += (float) $item['line_subtotal_tax'];
		}
		return $total;
	}

	/**
	 * "120 cm", "6 pieces" or "" for a cart line.
	 *
	 * @param array $item Cart item.
	 * @return string
	 */
	private static function amount_text( $item ) {
		$qty = (int) $item['quantity'];
		if ( AIMP_Catalog::sold_per_10cm( $item['data'] ) ) {
			return sprintf(
				/* translators: %s: length in cm */
				__( '%s cm', 'atelier-irisee-master-plugin' ),
				AIMP_I18n::number( $qty * AIMP_Catalog::FABRIC_UNIT_CM )
			);
		}
		// Sets and rolls: "2 × set of 6", "1 × roll of 3 m".
		$text = AIMP_Notions::qty_text( $item['data'], $qty );
		if ( '' !== $text ) {
			return $text;
		}
		/* translators: %d: number of pieces */
		return sprintf( _n( '%d piece', '%d pieces', $qty, 'atelier-irisee-master-plugin' ), $qty );
	}

	/**
	 * The cart split into configurator sets and single products.
	 *
	 * @return array [ sets: [ [ label, total, regular (before the kit discount), remove_url, items: [ … ] ] ], singles: [ … ] ]
	 */
	public static function contents() {
		$sets    = array();
		$singles = array();
		// Fabrics that already have a dog bandana in the cart (AIMP_Klaus): no offer next to them.
		$bandana_fabrics = array();
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! $product instanceof WC_Product || ! $product->exists() || $item['quantity'] <= 0 ) {
				continue;
			}
			$meta = ( isset( $item[ AIMP_Cart::KEY ] ) && is_array( $item[ AIMP_Cart::KEY ] ) ) ? $item[ AIMP_Cart::KEY ] : null;
			$line = array(
				'key'       => $key,
				'item'      => $item,
				'product'   => $product,
				'name'      => wp_strip_all_tags( $product->get_name() ),
				// Gift cards: the chosen design.
				'image'     => apply_filters( 'woocommerce_cart_item_thumbnail', $product->get_image( 'woocommerce_thumbnail' ), $item, $key ),
				'permalink' => $product->is_visible() ? $product->get_permalink( $item ) : '',
				'price'     => WC()->cart->get_product_price( $product ),
				'subtotal'  => WC()->cart->get_product_subtotal( $product, $item['quantity'] ),
				'amount'    => self::amount_text( $item ),
				'role'      => $meta ? (string) $meta['role'] : '',
				// The sale discount on this line (AIMP_Sale), 0: none.
				'sale'      => class_exists( 'AIMP_Sale' ) ? AIMP_Sale::line_percent( $item ) : 0,
			);
			if ( $meta ) {
				$group = (string) $meta['group'];
				if ( ! isset( $sets[ $group ] ) ) {
					$sets[ $group ] = array(
						'label'      => (string) $meta['label'],
						'total'      => 0,
						'regular'    => 0,
						'remove_url' => wc_get_cart_remove_url( $key ),
						'finish'     => '',
						'discount'   => AIMP_Cart::item_discount( $item ),
						'sale'       => $line['sale'],
						'items'      => array(),
						'group'      => $group,
						// The kit's fabric and whether it already has a dog bandana (AIMP_Klaus offer).
						'fabric'     => 0,
						'bandana'    => false,
					);
				}
				if ( 'fabric' === $line['role'] ) {
					$sets[ $group ]['fabric'] = (int) $item['product_id'];
				}
				if ( 'bandana_fabric' === $line['role'] ) {
					$bandana_fabrics[] = (int) $item['product_id'];
				}
				if ( 0 === strpos( $line['role'], 'bandana' ) || ( 'pattern' === $line['role'] && class_exists( 'AIMP_Klaus' ) && AIMP_Klaus::is_klaus( $product ) ) ) {
					$sets[ $group ]['bandana'] = true;
				}
				$sets[ $group ]['total']  += self::line_total( $item );
				// Before the sewing project kit discount, for showing it crossed out.
				$line['regular']             = AIMP_Cart::undiscounted_price( $product, $item ) * (int) $item['quantity'];
				$sets[ $group ]['regular'] += $line['regular'];
				$sets[ $group ]['items'][] = $line;
				if ( 'pattern' === $line['role'] ) {
					$sets[ $group ]['remove_url'] = wc_get_cart_remove_url( $key );
					// The finish the customer chose (buttons or a cord, …), shown under the kit's title.
					$sets[ $group ]['finish'] = isset( $meta['finish'] ) ? (string) $meta['finish'] : '';
				}
			} else {
				// Before the sale discount, for showing it crossed out.
				if ( $line['sale'] ) {
					$line['regular'] = AIMP_Cart::undiscounted_price( $product, $item ) * (int) $item['quantity'];
				}
				$singles[] = $line;
			}
		}

		$order = array_flip( self::ROLE_ORDER );
		foreach ( $sets as &$set ) {
			usort(
				$set['items'],
				function ( $a, $b ) use ( $order ) {
					$pa = isset( $order[ $a['role'] ] ) ? $order[ $a['role'] ] : 99;
					$pb = isset( $order[ $b['role'] ] ) ? $order[ $b['role'] ] : 99;
					return $pa - $pb;
				}
			);
		}
		unset( $set );

		return array(
			'sets'            => array_values( $sets ),
			'singles'         => $singles,
			'bandana_fabrics' => array_values( array_unique( $bandana_fabrics ) ),
		);
	}

	/**
	 * The amount field of a single product: ‹ amount ›, in cm (steps of 10) for products sold per 10 cm.
	 *
	 * @param array $line Line from contents().
	 * @return string
	 */
	public static function stepper_html( $line ) {
		$product = $line['product'];
		$qty     = (int) $line['item']['quantity'];
		if ( $product->is_sold_individually() ) {
			return '<span class="aimp-cart-qty-fixed">1</span><input type="hidden" name="cart[' . esc_attr( $line['key'] ) . '][qty]" value="1">';
		}
		$per_10cm = AIMP_Catalog::sold_per_10cm( $product );
		$factor   = $per_10cm ? AIMP_Catalog::FABRIC_UNIT_CM : 1;
		$max      = (int) $product->get_max_purchase_quantity();
		$name     = $per_10cm ? 'aimp_cart_cm[' . $line['key'] . ']' : 'cart[' . $line['key'] . '][qty]';
		return sprintf(
			'<div class="aimp-stepper" data-aimp-cart-stepper><button type="button" class="aimp-stepper-btn" data-dir="-1" aria-label="%1$s">‹</button><input type="number" class="aimp-stepper-input" inputmode="numeric" name="%2$s" value="%3$d" min="0" step="%4$d"%5$s aria-label="%6$s">%7$s<button type="button" class="aimp-stepper-btn" data-dir="1" aria-label="%8$s">›</button></div>',
			esc_attr__( 'Less', 'atelier-irisee-master-plugin' ),
			esc_attr( $name ),
			$qty * $factor,
			$factor,
			$max > 0 ? ' max="' . (int) ( $max * $factor ) . '"' : '',
			esc_attr( $per_10cm ? __( 'Length in cm', 'atelier-irisee-master-plugin' ) : __( 'Quantity', 'atelier-irisee-master-plugin' ) ),
			$per_10cm ? '<span class="aimp-stepper-unit">' . esc_html__( 'cm', 'atelier-irisee-master-plugin' ) . '</span>' : '',
			esc_attr__( 'More', 'atelier-irisee-master-plugin' )
		);
	}

	/**
	 * Read-only overview of the cart for the checkout: sewing project kits as one product, then the other
	 * products, with pictures, amounts and prices.
	 *
	 * @return string
	 */
	public static function summary_html() {
		$contents = self::contents();
		ob_start();
		?>
		<ul class="aimp-os">
			<?php foreach ( $contents['sets'] as $aimp_set ) : ?>
				<li class="aimp-os-set">
					<p class="aimp-os-set-title">
						<?php
						/* translators: %s: pattern name and size */
						echo esc_html( sprintf( __( 'Sewing project kit: %s', 'atelier-irisee-master-plugin' ), $aimp_set['label'] ) );
						?>
					</p>
					<?php if ( '' !== $aimp_set['finish'] ) : ?>
						<p class="aimp-os-set-finish"><?php echo esc_html( self::finish_text( $aimp_set['finish'] ) ); ?></p>
					<?php endif; ?>
					<ul class="aimp-os-items">
						<?php foreach ( $aimp_set['items'] as $aimp_line ) : ?>
							<li class="aimp-os-item">
								<span class="aimp-os-thumb"><?php echo wp_kses_post( $aimp_line['image'] ); ?></span>
								<span class="aimp-os-name">
									<?php echo esc_html( $aimp_line['name'] ); ?>
									<?php if ( 'pattern' !== $aimp_line['role'] ) : ?>
										<small><?php echo esc_html( $aimp_line['amount'] ); ?></small>
									<?php endif; ?>
								</span>
								<span class="aimp-os-price">
									<?php if ( ( $aimp_set['discount'] || $aimp_set['sale'] ) && $aimp_line['regular'] > 0 ) : ?>
										<del><?php echo wp_kses_post( wc_price( $aimp_line['regular'] ) ); ?></del>
									<?php endif; ?>
									<?php echo wp_kses_post( $aimp_line['subtotal'] ); ?>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
					<p class="aimp-os-set-total">
						<span><?php esc_html_e( 'Set total', 'atelier-irisee-master-plugin' ); ?></span>
						<strong>
							<?php if ( ( $aimp_set['discount'] || $aimp_set['sale'] ) && $aimp_set['regular'] > $aimp_set['total'] ) : ?>
								<del><?php echo wp_kses_post( wc_price( $aimp_set['regular'] ) ); ?></del>
							<?php endif; ?>
							<?php echo wp_kses_post( wc_price( $aimp_set['total'] ) ); ?>
						</strong>
					</p>
				</li>
			<?php endforeach; ?>
			<?php foreach ( $contents['singles'] as $aimp_line ) : ?>
				<li class="aimp-os-item aimp-os-single">
					<span class="aimp-os-thumb"><?php echo wp_kses_post( $aimp_line['image'] ); ?></span>
					<span class="aimp-os-name">
						<?php echo esc_html( $aimp_line['name'] ); ?>
						<?php echo wc_get_formatted_cart_item_data( $aimp_line['item'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce HTML. ?>
						<small><?php echo esc_html( $aimp_line['amount'] ); ?></small>
					</span>
					<span class="aimp-os-price"><?php if ( ! empty( $aimp_line['regular'] ) ) : ?><del><?php echo wp_kses_post( wc_price( $aimp_line['regular'] ) ); ?></del> <?php endif; ?><?php echo wp_kses_post( $aimp_line['subtotal'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
		return ob_get_clean();
	}

	/**
	 * "Finish: Buttons", under a kit's title.
	 *
	 * @param string $finish Name of the chosen finish.
	 * @return string
	 */
	public static function finish_text( $finish ) {
		/* translators: %s: name of the chosen finish, e.g. "Buttons" */
		return sprintf( __( 'Finish: %s', 'atelier-irisee-master-plugin' ), $finish );
	}

	/**
	 * Number of products in the overview (each product of a sewing project kit counts).
	 *
	 * @return int
	 */
	public static function summary_count() {
		$contents = self::contents();
		$count    = count( $contents['singles'] );
		foreach ( $contents['sets'] as $set ) {
			$count += count( $set['items'] ); // Each product of a kit (the list shows them all).
		}
		return $count;
	}

	/**
	 * Four best sellers in stock, for the empty cart (cached for an hour).
	 *
	 * @return WC_Product[]
	 */
	private static function popular() {
		$key = 'aimp_cart_popular_' . AIMP_Shop::cache_version();
		$ids = get_transient( $key );
		if ( ! is_array( $ids ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 4,
					'fields'         => 'ids',
					'meta_key'       => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- cached.
					'orderby'        => array(
						'meta_value_num' => 'DESC',
						'date'           => 'DESC',
					),
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- cached.
						array(
							'taxonomy' => 'product_visibility',
							'field'    => 'name',
							'terms'    => array( 'exclude-from-catalog', 'outofstock' ),
							'operator' => 'NOT IN',
						),
					),
				)
			);
			set_transient( $key, $ids, HOUR_IN_SECONDS );
		}
		return array_values( array_filter( array_map( 'wc_get_product', $ids ) ) );
	}

	private static function configurator_url() {
		$page = AIMP_Settings::get( 'configurator_page' );
		return ( $page && 'publish' === get_post_status( $page ) ) ? get_permalink( $page ) : '';
	}

	/* ------------------------------------------------------------------
	 * Page
	 * ------------------------------------------------------------------ */

	public static function shortcode() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '';
		}
		if ( ! wp_style_is( 'aimp-cart', 'registered' ) ) {
			AIMP_Shortcode::register_assets();
			self::register_assets();
		}
		wp_enqueue_style( 'aimp-cart' );
		wp_enqueue_script( 'aimp-cart' );

		// What WooCommerce's own cart page does before showing the cart.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce's shipping calculator checks its nonce.
		if ( ! empty( $_POST['calc_shipping'] ) && class_exists( 'WC_Shortcode_Cart' ) ) {
			WC_Shortcode_Cart::calculate_shipping();
		}
		do_action( 'woocommerce_check_cart_items' );
		WC()->cart->calculate_totals();

		$data = array(
			'contents'   => self::contents(),
			'empty'      => WC()->cart->is_empty(),
			'shop_url'   => wc_get_page_permalink( 'shop' ),
			'cart_url'   => wc_get_cart_url(),
			'crosssells' => array_slice( array_filter( array_map( 'wc_get_product', WC()->cart->get_cross_sells() ) ), 0, 4 ),
			'popular'    => WC()->cart->is_empty() ? self::popular() : array(),
			'kit_url'    => WC()->cart->is_empty() ? self::configurator_url() : '',
		);

		ob_start();
		$template = locate_template( 'atelier-irisee/cart.php' );
		include $template ? $template : AIMP_PLUGIN_DIR . 'templates/cart.php';
		return ob_get_clean();
	}
}
