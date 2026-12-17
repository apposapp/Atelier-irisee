<?php
/**
 * Cart page ([atelier_irisee_cart]).
 *
 * Copy this file to yourtheme/atelier-irisee/cart.php to change the markup.
 *
 * @var array $data contents (sets, singles), empty, shop_url, cart_url, crosssells.
 *
 * @package AtelierIriseeMasterPlugin
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="aimp-configurator aimp-cart woocommerce">
	<?php echo AIMP_Page_Header::hidden_h1(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in hidden_h1(). ?>

	<?php if ( ! $data['empty'] ) : ?>
		<?php // "Continue shopping" at the top left: back to the last shop page visited (cart.js). ?>
		<p class="aimp-cart-top"><a class="aimp-cart-continue" href="<?php echo esc_url( AIMP_Search::results_url() ); ?>" data-aimp-continue><span aria-hidden="true">←</span> <?php esc_html_e( 'Continue shopping', 'atelier-irisee-master-plugin' ); ?></a></p>
	<?php endif; ?>

	<?php wc_print_notices(); ?>

	<?php // Guests: the welcome discount for creating an account. ?>
	<?php echo ! $data['empty'] && class_exists( 'AIMP_Coupons' ) ? AIMP_Coupons::offer_html( 'cart' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in offer_html(). ?>

	<?php if ( $data['empty'] ) : ?>
		<div class="aimp-cart-empty">
			<p><?php esc_html_e( 'Your cart is empty.', 'atelier-irisee-master-plugin' ); ?></p>
			<a class="aimp-button" href="<?php echo esc_url( $data['shop_url'] ); ?>"><?php esc_html_e( 'Browse the shop', 'atelier-irisee-master-plugin' ); ?></a>
		</div>

		<?php if ( ! empty( $data['popular'] ) || ! empty( $data['kit_url'] ) ) : ?>
			<?php // Something to start with: best sellers and the sewing project kit configurator. ?>
			<section class="aimp-product-section aimp-cart-suggestions">
				<h3><?php esc_html_e( 'Popular right now', 'atelier-irisee-master-plugin' ); ?></h3>
				<ul class="aimp-grid aimp-product-cards aimp-cart-suggestion-grid">
					<?php if ( ! empty( $data['kit_url'] ) ) : ?>
						<?php
						$aimp_kit_image = AIMP_Settings::get( 'overview_img_configurator' );
						$aimp_kit_image = $aimp_kit_image ? wp_get_attachment_image_url( $aimp_kit_image, 'woocommerce_thumbnail' ) : '';
						?>
						<li class="aimp-product-card aimp-cart-kit-card">
							<a class="aimp-card" href="<?php echo esc_url( $data['kit_url'] ); ?>">
								<span class="aimp-card-image">
									<?php if ( $aimp_kit_image ) : ?>
										<img src="<?php echo esc_url( $aimp_kit_image ); ?>" alt="<?php esc_attr_e( 'Sewing kit', 'atelier-irisee-master-plugin' ); ?>" loading="lazy">
									<?php endif; ?>
								</span>
								<span class="aimp-card-name"><?php esc_html_e( 'Create your sewing kit', 'atelier-irisee-master-plugin' ); ?></span>
								<span class="aimp-card-price"><?php esc_html_e( 'Pattern, fabric and haberdashery together', 'atelier-irisee-master-plugin' ); ?></span>
							</a>
						</li>
					<?php endif; ?>
					<?php
					foreach ( (array) $data['popular'] as $aimp_popular ) {
						echo AIMP_Product_Page::card_html( $aimp_popular ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html().
					}
					?>
				</ul>
			</section>
		<?php endif; ?>
	<?php else : ?>

		<div class="aimp-cart-layout">
			<form class="aimp-cart-items" action="<?php echo esc_url( $data['cart_url'] ); ?>" method="post">

				<?php foreach ( $data['contents']['sets'] as $aimp_set ) : ?>
					<?php // A configurator set: one product, amounts locked. ?>
					<section class="aimp-cart-set">
						<a class="aimp-cart-remove aimp-cart-remove--x aimp-cart-set-x" href="<?php echo esc_url( $aimp_set['remove_url'] ); ?>" aria-label="<?php esc_attr_e( 'Remove this set', 'atelier-irisee-master-plugin' ); ?>">×</a>
						<div class="aimp-cart-set-head">
							<h3 class="aimp-cart-set-title">
								<?php
								/* translators: %s: pattern name and size */
								echo esc_html( sprintf( __( 'Sewing project kit: %s', 'atelier-irisee-master-plugin' ), $aimp_set['label'] ) );
								?>
							</h3>
							<a class="aimp-cart-remove" href="<?php echo esc_url( $aimp_set['remove_url'] ); ?>" aria-label="<?php esc_attr_e( 'Remove this set', 'atelier-irisee-master-plugin' ); ?>"><?php esc_html_e( 'Remove set', 'atelier-irisee-master-plugin' ); ?></a>
						</div>
						<?php if ( ! empty( $aimp_set['finish'] ) ) : ?>
							<p class="aimp-cart-set-finish"><?php echo esc_html( AIMP_Cart_Page::finish_text( $aimp_set['finish'] ) ); ?></p>
						<?php endif; ?>
						<ul class="aimp-cart-set-items">
							<?php foreach ( $aimp_set['items'] as $aimp_line ) : ?>
								<li class="aimp-cart-set-item">
									<span class="aimp-cart-thumb"><?php echo wp_kses_post( $aimp_line['image'] ); ?></span>
									<span class="aimp-cart-set-name">
										<?php if ( $aimp_line['permalink'] ) : ?>
											<a href="<?php echo esc_url( $aimp_line['permalink'] ); ?>"><?php echo esc_html( $aimp_line['name'] ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $aimp_line['name'] ); ?>
										<?php endif; ?>
										<?php if ( 'pattern' !== $aimp_line['role'] ) : ?>
											<small><?php echo esc_html( $aimp_line['amount'] ); ?></small>
										<?php endif; ?>
									</span>
									<span class="aimp-cart-set-price">
										<?php if ( isset( $aimp_line['regular'] ) && $aimp_line['regular'] > 0 && ( $aimp_set['discount'] || $aimp_set['sale'] ) ) : ?>
											<del><?php echo wp_kses_post( wc_price( $aimp_line['regular'] ) ); ?></del>
										<?php endif; ?>
										<?php echo wp_kses_post( $aimp_line['subtotal'] ); ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
						<p class="aimp-cart-set-total">
							<span><?php esc_html_e( 'Set total', 'atelier-irisee-master-plugin' ); ?></span>
							<strong>
								<?php if ( ( $aimp_set['discount'] || $aimp_set['sale'] ) && $aimp_set['regular'] > $aimp_set['total'] ) : ?>
									<del><?php echo wp_kses_post( wc_price( $aimp_set['regular'] ) ); ?></del>
								<?php endif; ?>
								<?php echo wp_kses_post( wc_price( $aimp_set['total'] ) ); ?>
							</strong>
						</p>
						<?php if ( $aimp_set['discount'] ) : ?>
							<p class="aimp-cart-kit-discount">
								<?php
								/* translators: %d: discount percentage */
								echo esc_html( sprintf( __( 'Sewing project kit discount: −%d%%', 'atelier-irisee-master-plugin' ), (int) $aimp_set['discount'] ) );
								?>
							</p>
						<?php endif; ?>
						<?php if ( $aimp_set['sale'] ) : ?>
							<p class="aimp-cart-kit-discount aimp-cart-sale-note"><?php echo esc_html( AIMP_Sale::title() . ' −' . (int) $aimp_set['sale'] . '%' ); ?></p>
						<?php endif; ?>
						<p class="aimp-help aimp-cart-locked"><?php esc_html_e( 'The amounts of a set are fixed by the size.', 'atelier-irisee-master-plugin' ); ?></p>
						<?php
						// The matching dog bandana for this kit's fabric (AIMP_Klaus), with the kit's discount.
						if ( class_exists( 'AIMP_Klaus' ) && $aimp_set['fabric'] && ! $aimp_set['bandana'] ) {
							echo AIMP_Klaus::slot( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in slot().
								array(
									'fabric'   => $aimp_set['fabric'],
									'mode'     => 'add',
									'discount' => (int) $aimp_set['discount'],
									'group'    => $aimp_set['group'],
								)
							);
						}
						?>
					</section>
				<?php endforeach; ?>

				<?php if ( $data['contents']['singles'] ) : ?>
					<ul class="aimp-cart-singles">
						<?php foreach ( $data['contents']['singles'] as $aimp_line ) : ?>
							<li class="aimp-cart-single">
								<span class="aimp-cart-thumb"><?php echo wp_kses_post( $aimp_line['image'] ); ?></span>
								<div class="aimp-cart-single-info">
									<?php if ( $aimp_line['permalink'] ) : ?>
										<a class="aimp-cart-single-name" href="<?php echo esc_url( $aimp_line['permalink'] ); ?>"><?php echo esc_html( $aimp_line['name'] ); ?></a>
									<?php else : ?>
										<span class="aimp-cart-single-name"><?php echo esc_html( $aimp_line['name'] ); ?></span>
									<?php endif; ?>
									<?php echo wc_get_formatted_cart_item_data( $aimp_line['item'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce HTML. ?>
									<span class="aimp-cart-single-price"><?php echo wp_kses_post( $aimp_line['price'] ); ?><?php echo '' !== AIMP_Catalog::price_suffix( $aimp_line['product'] ) ? ' <small>' . esc_html( AIMP_Catalog::price_suffix( $aimp_line['product'] ) ) . '</small>' : ''; ?></span>
								</div>
								<div class="aimp-cart-single-qty"><?php echo AIMP_Cart_Page::stepper_html( $aimp_line ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in stepper_html(). ?></div>
								<span class="aimp-cart-single-subtotal"><?php if ( ! empty( $aimp_line['regular'] ) ) : ?><del><?php echo wp_kses_post( wc_price( $aimp_line['regular'] ) ); ?></del> <?php endif; ?><?php echo wp_kses_post( $aimp_line['subtotal'] ); ?><?php if ( ! empty( $aimp_line['sale'] ) ) : ?><small class="aimp-cart-sale-note"><?php echo esc_html( AIMP_Sale::title() . ' −' . (int) $aimp_line['sale'] . '%' ); ?></small><?php endif; ?></span>
								<a class="aimp-cart-remove aimp-cart-remove--x" href="<?php echo esc_url( wc_get_cart_remove_url( $aimp_line['key'] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Remove %s from your cart', 'atelier-irisee-master-plugin' ), $aimp_line['name'] ) ); ?>">×</a>
								<?php
								// A fabric bought on its own: the matching dog bandana as a set of its own (AIMP_Klaus).
								if ( class_exists( 'AIMP_Klaus' ) && AIMP_Klaus::is_fabric( $aimp_line['product'] ) && ! in_array( (int) $aimp_line['item']['product_id'], $data['contents']['bandana_fabrics'], true ) ) {
									echo AIMP_Klaus::slot( array( 'fabric' => (int) $aimp_line['item']['product_id'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in slot().
								}
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<div class="aimp-cart-actions">
					<div class="aimp-cart-coupon">
						<label class="screen-reader-text" for="aimp-coupon-code"><?php esc_html_e( 'Discount code', 'atelier-irisee-master-plugin' ); ?></label>
						<input type="text" id="aimp-coupon-code" name="coupon_code" value="" placeholder="<?php esc_attr_e( 'Discount code', 'atelier-irisee-master-plugin' ); ?>">
						<button type="submit" class="aimp-button" name="apply_coupon" value="1"><?php esc_html_e( 'Apply', 'atelier-irisee-master-plugin' ); ?></button>
					</div>
					<?php if ( $data['contents']['singles'] ) : ?>
						<button type="submit" class="aimp-button aimp-cart-update" name="update_cart" value="1"><?php esc_html_e( 'Update cart', 'atelier-irisee-master-plugin' ); ?></button>
					<?php endif; ?>
					<?php wp_nonce_field( 'woocommerce-cart', 'woocommerce-cart-nonce' ); ?>
				</div>
			</form>

			<aside class="aimp-cart-side">
				<?php woocommerce_cart_totals(); ?>
				<?php echo AIMP_Trust::cart_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in cart_html(). ?>
			</aside>
		</div>

		<?php if ( $data['crosssells'] ) : ?>
			<section class="aimp-product-section aimp-cart-cross">
				<h3><?php esc_html_e( 'You may also like', 'atelier-irisee-master-plugin' ); ?></h3>
				<ul class="aimp-grid aimp-product-cards">
					<?php
					foreach ( $data['crosssells'] as $aimp_cross ) {
						echo AIMP_Product_Page::card_html( $aimp_cross ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html().
					}
					?>
				</ul>
			</section>
		<?php endif; ?>
	<?php endif; ?>
</div>
