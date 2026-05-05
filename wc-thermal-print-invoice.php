<?php
/**
 * Plugin Name: WooCommerce Thermal Print Invoice
 * Description: Adds printable thermal receipt pages for WooCommerce orders without generating PDFs. Supports HPOS, signed short-lived URLs, fees/refunds/variations, tax-display setting, in-browser logo dithering, HTML CODE128 barcode, sample test prints, GitHub-releases auto-update, and optional WebUSB ESC/POS direct printing.
 * Version: 2.4.0
 * Author: Revamped GY
 * Author URI: https://revamped.gy
 * Text Domain: wc-thermal-print-invoice
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * WC tested up to: 9.4
 */

if (!defined('ABSPATH')) {
	exit;
}

add_action('before_woocommerce_init', function () {
	if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
	}
});

if (!class_exists('WC_Thermal_Print_Invoice')) {

	class WC_Thermal_Print_Invoice {

		const OPTION_KEY = 'wc_tpi_settings';
		const NONCE_ACTION = 'wc_tpi_print_receipt';

		public function __construct() {
			add_action('admin_menu', array($this, 'add_settings_page'));
			add_action('admin_init', array($this, 'register_settings'));

			add_filter('manage_edit-shop_order_columns', array($this, 'add_order_list_column'));
			add_action('manage_shop_order_posts_custom_column', array($this, 'render_order_list_column'), 10, 2);

			add_filter('woocommerce_shop_order_list_table_columns', array($this, 'add_order_list_column'));
			add_action('woocommerce_shop_order_list_table_custom_column', array($this, 'render_hpos_order_list_column'), 10, 2);

			add_action('woocommerce_admin_order_data_after_order_details', array($this, 'add_admin_order_button'));
			add_action('woocommerce_order_details_after_order_table', array($this, 'add_customer_order_button'));

			add_action('admin_post_wc_tpi_print_receipt', array($this, 'render_receipt_page'));
		}

		public function get_settings() {
			$defaults = array(
				'paper_width'        => '58',
				'auto_print'         => 'yes',
				'print_engine'       => 'browser',
				'print_format'       => 'image',
				'show_logo'          => 'no',
				'show_sku'           => 'no',
				'show_payment'       => 'yes',
				'show_customer'      => 'yes',
				'footer_text'        => 'Thank you for your order',
				'store_phone'        => '',
				'header_note'        => '',
				'store_name_override' => '',
			);

			$saved = get_option(self::OPTION_KEY, array());

			if (!is_array($saved)) {
				$saved = array();
			}

			$merged = wp_parse_args($saved, $defaults);

			// Locked settings — always force these regardless of saved values, so the
			// plugin stays on the configuration that produces the best print output for
			// 58 mm thermal printers via the browser print dialog.
			$merged['paper_width']  = '58';
			$merged['print_engine'] = 'browser';
			$merged['print_format'] = 'image';

			return $merged;
		}

		public function add_settings_page() {
			add_submenu_page(
				'woocommerce',
				__('Thermal Receipt Settings', 'wc-thermal-print-invoice'),
				__('Thermal Receipt', 'wc-thermal-print-invoice'),
				'manage_woocommerce',
				'wc-thermal-print-invoice',
				array($this, 'render_settings_page')
			);
		}

		public function register_settings() {
			register_setting(
				'wc_tpi_settings_group',
				self::OPTION_KEY,
				array($this, 'sanitize_settings')
			);
		}

		public function sanitize_settings($input) {
			$output = array();
			// Locked: always 58 mm paper, browser print dialog, image render. Not exposed in UI.
			$output['paper_width']         = '58';
			$output['print_engine']        = 'browser';
			$output['print_format']        = 'image';
			$output['auto_print']          = !empty($input['auto_print']) ? 'yes' : 'no';
			$output['show_logo']           = !empty($input['show_logo']) ? 'yes' : 'no';
			$output['show_sku']            = !empty($input['show_sku']) ? 'yes' : 'no';
			$output['show_payment']        = !empty($input['show_payment']) ? 'yes' : 'no';
			$output['show_customer']       = !empty($input['show_customer']) ? 'yes' : 'no';
			$output['footer_text']         = isset($input['footer_text']) ? sanitize_textarea_field($input['footer_text']) : '';
			$output['store_phone']         = isset($input['store_phone']) ? sanitize_text_field($input['store_phone']) : '';
			$output['header_note']         = isset($input['header_note']) ? sanitize_textarea_field($input['header_note']) : '';
			$output['store_name_override'] = isset($input['store_name_override']) ? sanitize_text_field($input['store_name_override']) : '';

			return $output;
		}

		public function render_settings_page() {
			if (!current_user_can('manage_woocommerce')) {
				return;
			}

			$settings = $this->get_settings();
			?>
			<div class="wrap">
				<h1><?php esc_html_e('Thermal Receipt Settings', 'wc-thermal-print-invoice'); ?></h1>

				<p style="max-width:780px;font-size:14px;">
					<?php esc_html_e('Customise what appears on the receipts your 58 mm thermal printer prints. The plugin is pre-tuned for the best print quality, so you only need to choose what information to show. When you print, set the paper size to', 'wc-thermal-print-invoice'); ?>
					<strong>Custom 58 × 210 mm</strong>,
					<?php esc_html_e('scale to', 'wc-thermal-print-invoice'); ?> <strong>100 %</strong>,
					<?php esc_html_e('and margins to', 'wc-thermal-print-invoice'); ?> <strong>None</strong>.
				</p>

				<form method="post" action="options.php">
					<?php settings_fields('wc_tpi_settings_group'); ?>

					<h2 style="margin-top:1.6em;"><?php esc_html_e('Branding', 'wc-thermal-print-invoice'); ?></h2>
					<p class="description" style="max-width:780px;"><?php esc_html_e('How your business name, logo, and contact appear at the top of every receipt.', 'wc-thermal-print-invoice'); ?></p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wc-tpi-store-name"><?php esc_html_e('Business name on receipt', 'wc-thermal-print-invoice'); ?></label></th>
							<td>
								<input type="text" id="wc-tpi-store-name" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[store_name_override]" value="<?php echo esc_attr($settings['store_name_override']); ?>" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>">
								<p class="description"><?php esc_html_e('The name printed in big bold letters at the top of every receipt. Type it exactly the way you want it to appear — case, hyphens, and spacing are preserved. Leave blank to use your WordPress site title.', 'wc-thermal-print-invoice'); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><label for="wc-tpi-store-phone"><?php esc_html_e('Business phone number', 'wc-thermal-print-invoice'); ?></label></th>
							<td>
								<input type="text" id="wc-tpi-store-phone" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[store_phone]" value="<?php echo esc_attr($settings['store_phone']); ?>">
								<p class="description"><?php esc_html_e('Optional. Printed under your business name. Customers can call this number with questions about their order.', 'wc-thermal-print-invoice'); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php esc_html_e('Show your logo', 'wc-thermal-print-invoice'); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[show_logo]" value="1" <?php checked($settings['show_logo'], 'yes'); ?>>
									<?php esc_html_e('Print my business logo at the top of every receipt', 'wc-thermal-print-invoice'); ?>
								</label>
								<p class="description"><?php
									printf(
										/* translators: %s: link to Site Identity panel */
										esc_html__('Upload your logo at %s. For the cleanest print, use a black-on-white PNG with simple shapes (avoid thin lines and detailed shading — they fade on thermal paper).', 'wc-thermal-print-invoice'),
										'<a href="' . esc_url(admin_url('customize.php?autofocus[section]=title_tagline')) . '" target="_blank">' . esc_html__('Appearance → Customize → Site Identity', 'wc-thermal-print-invoice') . '</a>'
									);
								?></p>
							</td>
						</tr>
					</table>

					<h2 style="margin-top:2em;"><?php esc_html_e('What to print on receipts', 'wc-thermal-print-invoice'); ?></h2>
					<p class="description" style="max-width:780px;"><?php esc_html_e('Choose which order details appear on each receipt. Leave the boxes ticked to print the information; untick to hide it.', 'wc-thermal-print-invoice'); ?></p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e('Customer details', 'wc-thermal-print-invoice'); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[show_customer]" value="1" <?php checked($settings['show_customer'], 'yes'); ?>>
									<?php esc_html_e('Print the customer\'s name, phone number, and email', 'wc-thermal-print-invoice'); ?>
								</label>
								<p class="description"><?php esc_html_e('Useful for delivery orders and pick-ups. Turn off for in-store sales where the customer doesn\'t need their details on the receipt.', 'wc-thermal-print-invoice'); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php esc_html_e('Payment method', 'wc-thermal-print-invoice'); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[show_payment]" value="1" <?php checked($settings['show_payment'], 'yes'); ?>>
									<?php esc_html_e('Print how the customer paid (Cash, Card, Bank transfer, etc.)', 'wc-thermal-print-invoice'); ?>
								</label>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php esc_html_e('Product SKU', 'wc-thermal-print-invoice'); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[show_sku]" value="1" <?php checked($settings['show_sku'], 'yes'); ?>>
									<?php esc_html_e('Print the SKU (stock code) under each product name', 'wc-thermal-print-invoice'); ?>
								</label>
								<p class="description"><?php esc_html_e('SKUs are the stock-keeping codes you set on each product. Useful for inventory and returns.', 'wc-thermal-print-invoice'); ?></p>
							</td>
						</tr>
					</table>

					<h2 style="margin-top:2em;"><?php esc_html_e('Custom messages', 'wc-thermal-print-invoice'); ?></h2>
					<p class="description" style="max-width:780px;"><?php esc_html_e('Optional notes printed at the top and bottom of every receipt.', 'wc-thermal-print-invoice'); ?></p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wc-tpi-header-note"><?php esc_html_e('Header note', 'wc-thermal-print-invoice'); ?></label></th>
							<td>
								<textarea id="wc-tpi-header-note" class="large-text" rows="3" name="<?php echo esc_attr(self::OPTION_KEY); ?>[header_note]"><?php echo esc_textarea($settings['header_note']); ?></textarea>
								<p class="description"><?php esc_html_e('Appears just under your business name. Common uses: tagline, opening hours, social media handle, or a special offer.', 'wc-thermal-print-invoice'); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><label for="wc-tpi-footer-text"><?php esc_html_e('Footer message', 'wc-thermal-print-invoice'); ?></label></th>
							<td>
								<textarea id="wc-tpi-footer-text" class="large-text" rows="3" name="<?php echo esc_attr(self::OPTION_KEY); ?>[footer_text]"><?php echo esc_textarea($settings['footer_text']); ?></textarea>
								<p class="description"><?php esc_html_e('Appears at the bottom of every receipt, just above the order barcode. Common uses: "Thank you for your order", a return-policy reminder, or a follow-us-on-social-media message.', 'wc-thermal-print-invoice'); ?></p>
							</td>
						</tr>
					</table>

					<h2 style="margin-top:2em;"><?php esc_html_e('Printing behaviour', 'wc-thermal-print-invoice'); ?></h2>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e('Open the print dialog automatically', 'wc-thermal-print-invoice'); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[auto_print]" value="1" <?php checked($settings['auto_print'], 'yes'); ?>>
									<?php esc_html_e('Pop up the print dialog as soon as a receipt page opens', 'wc-thermal-print-invoice'); ?>
								</label>
								<p class="description"><?php esc_html_e('Recommended. Saves a click each time you print a receipt. Turn off if you want to look at the receipt on screen first before printing.', 'wc-thermal-print-invoice'); ?></p>
							</td>
						</tr>
					</table>

					<?php submit_button(__('Save settings', 'wc-thermal-print-invoice')); ?>
				</form>

				<hr>
				<h2><?php esc_html_e('Preview & Test Print', 'wc-thermal-print-invoice'); ?></h2>

				<h3 style="margin-top:1em;"><?php esc_html_e('Synthetic sample (no real order needed)', 'wc-thermal-print-invoice'); ?></h3>
				<p><?php esc_html_e('Render a fabricated receipt with sample items, fees, and a customer note. Useful for dialling in fonts and printer density without burning real-order data.', 'wc-thermal-print-invoice'); ?></p>
				<p>
					<a class="button button-primary" target="_blank" href="<?php echo esc_url($this->get_sample_url(true)); ?>"><?php esc_html_e('Preview Sample', 'wc-thermal-print-invoice'); ?></a>
					<a class="button" target="_blank" href="<?php echo esc_url($this->get_sample_url(false)); ?>"><?php esc_html_e('Send Sample to Printer', 'wc-thermal-print-invoice'); ?></a>
				</p>

				<?php
				if (function_exists('wc_get_orders')) {
					$latest_orders = wc_get_orders(array(
						'limit'   => 1,
						'orderby' => 'date',
						'order'   => 'DESC',
					));
					echo '<h3 style="margin-top:1.5em;">' . esc_html__('Latest real order', 'wc-thermal-print-invoice') . '</h3>';
					if (!empty($latest_orders) && $latest_orders[0] instanceof WC_Order) {
						$latest_order     = $latest_orders[0];
						$latest_preview   = $this->get_preview_url($latest_order->get_id());
						$latest_print_url = $this->get_print_url($latest_order->get_id());
						echo '<p>';
						echo '<a class="button button-primary" target="_blank" href="' . esc_url($latest_preview) . '">';
						echo esc_html(sprintf(__('Preview Order #%s', 'wc-thermal-print-invoice'), $latest_order->get_order_number()));
						echo '</a> ';
						echo '<a class="button" target="_blank" href="' . esc_url($latest_print_url) . '">';
						echo esc_html__('Send to Printer', 'wc-thermal-print-invoice');
						echo '</a>';
						echo '</p>';
					} else {
						echo '<p><em>' . esc_html__('No real orders yet — use the synthetic sample above.', 'wc-thermal-print-invoice') . '</em></p>';
					}
				}
				?>
			</div>
			<?php
		}

		public function add_order_list_column($columns) {
			$new_columns = array();

			foreach ($columns as $key => $label) {
				$new_columns[$key] = $label;

				if ($key === 'order_status') {
					$new_columns['wc_tpi_print'] = __('Receipt', 'wc-thermal-print-invoice');
				}
			}

			if (!isset($new_columns['wc_tpi_print'])) {
				$new_columns['wc_tpi_print'] = __('Receipt', 'wc-thermal-print-invoice');
			}

			return $new_columns;
		}

		public function render_order_list_column($column, $post_id) {
			if ($column !== 'wc_tpi_print') {
				return;
			}

			$order = wc_get_order($post_id);
			if (!$order) {
				return;
			}

			$this->print_order_list_buttons($order);
		}

		public function render_hpos_order_list_column($column_name, $order) {
			if ($column_name !== 'wc_tpi_print') {
				return;
			}

			if (!$order instanceof WC_Order) {
				return;
			}

			$this->print_order_list_buttons($order);
		}

		private function print_order_list_buttons($order) {
			$url         = $this->get_print_url($order->get_id());
			$preview_url = $this->get_preview_url($order->get_id());

			echo '<a class="button" target="_blank" href="' . esc_url($url) . '">' . esc_html__('Print', 'wc-thermal-print-invoice') . '</a> ';
			echo '<a class="button" target="_blank" href="' . esc_url($preview_url) . '">' . esc_html__('Preview', 'wc-thermal-print-invoice') . '</a>';
		}

		public function add_admin_order_button($order) {
			if (!$order instanceof WC_Order) {
				return;
			}

			$url         = $this->get_print_url($order->get_id());
			$preview_url = $this->get_preview_url($order->get_id());

			echo '<p>';
			echo '<a class="button button-primary" target="_blank" href="' . esc_url($url) . '">' . esc_html__('Print Thermal Receipt', 'wc-thermal-print-invoice') . '</a> ';
			echo '<a class="button" target="_blank" href="' . esc_url($preview_url) . '">' . esc_html__('Preview', 'wc-thermal-print-invoice') . '</a>';
			echo '</p>';
		}

		public function add_customer_order_button($order) {
			if (!$order instanceof WC_Order) {
				return;
			}

			$current_user_id = get_current_user_id();
			if (!$current_user_id || (int) $order->get_user_id() !== (int) $current_user_id) {
				return;
			}

			$url         = $this->get_print_url($order->get_id());
			$preview_url = $this->get_preview_url($order->get_id());

			echo '<p>';
			echo '<a class="button" target="_blank" href="' . esc_url($url) . '">' . esc_html__('Print Receipt', 'wc-thermal-print-invoice') . '</a> ';
			echo '<a class="button" target="_blank" href="' . esc_url($preview_url) . '">' . esc_html__('Preview', 'wc-thermal-print-invoice') . '</a>';
			echo '</p>';
		}

		const TOKEN_TTL = 900;

		private function get_token_secret() {
			return wp_salt('auth') . '|wc_tpi_token|v2';
		}

		public function generate_token($order_id) {
			$expires   = time() + self::TOKEN_TTL;
			$payload   = absint($order_id) . '|' . $expires;
			$signature = hash_hmac('sha256', $payload, $this->get_token_secret());
			return rtrim(strtr(base64_encode($payload . '|' . $signature), '+/', '-_'), '=');
		}

		public function verify_token($token, $order_id) {
			if (!is_string($token) || $token === '') {
				return false;
			}
			$padded  = strtr($token, '-_', '+/');
			$padding = strlen($padded) % 4;
			if ($padding > 0) {
				$padded .= str_repeat('=', 4 - $padding);
			}
			$decoded = base64_decode($padded, true);
			if ($decoded === false) {
				return false;
			}
			$parts = explode('|', $decoded);
			if (count($parts) !== 3) {
				return false;
			}
			list($token_order_id, $expires, $signature) = $parts;
			if ((int) $token_order_id !== (int) $order_id) {
				return false;
			}
			if ((int) $expires < time()) {
				return false;
			}
			$expected = hash_hmac('sha256', $token_order_id . '|' . $expires, $this->get_token_secret());
			return hash_equals($expected, $signature);
		}

		public function get_print_url($order_id) {
			return add_query_arg(array(
				'action'       => 'wc_tpi_print_receipt',
				'order_id'     => absint($order_id),
				'wc_tpi_token' => $this->generate_token($order_id),
			), admin_url('admin-post.php'));
		}

		public function get_preview_url($order_id) {
			return add_query_arg(array(
				'action'       => 'wc_tpi_print_receipt',
				'order_id'     => absint($order_id),
				'preview'      => '1',
				'wc_tpi_token' => $this->generate_token($order_id),
			), admin_url('admin-post.php'));
		}

		public function get_sample_url($preview = false) {
			$args = array(
				'action' => 'wc_tpi_print_receipt',
				'sample' => '1',
			);
			if ($preview) {
				$args['preview'] = '1';
			}
			return add_query_arg($args, admin_url('admin-post.php'));
		}

		public function can_view_order_receipt($order) {
			if (!$order instanceof WC_Order) {
				return false;
			}

			if (current_user_can('manage_woocommerce')) {
				return true;
			}

			$current_user_id = get_current_user_id();
			if (!$current_user_id) {
				return false;
			}

			return (int) $order->get_user_id() === (int) $current_user_id;
		}

		private function plain_price($amount, $currency) {
			return html_entity_decode(wp_strip_all_tags(wc_price($amount, array('currency' => $currency))), ENT_QUOTES, 'UTF-8');
		}

		/**
		 * Build a 2-line delivery-friendly address string. Prefers the shipping
		 * address (where the package goes), falls back to billing.
		 *   Line 1: street (address_1, plus address_2 appended if present)
		 *   Line 2: city + state + postcode
		 * Returns "" if no address is set.
		 */
		private function build_compact_address($order) {
			if (!$order instanceof WC_Order) {
				return '';
			}

			$shipping_a1 = trim((string) $order->get_shipping_address_1());
			$use_ship    = $shipping_a1 !== '';

			$a1       = $use_ship ? $shipping_a1                         : trim((string) $order->get_billing_address_1());
			$a2       = $use_ship ? trim((string) $order->get_shipping_address_2()) : trim((string) $order->get_billing_address_2());
			$city     = $use_ship ? trim((string) $order->get_shipping_city())     : trim((string) $order->get_billing_city());
			$state    = $use_ship ? trim((string) $order->get_shipping_state())    : trim((string) $order->get_billing_state());
			$postcode = $use_ship ? trim((string) $order->get_shipping_postcode()) : trim((string) $order->get_billing_postcode());

			if ($a1 === '' && $a2 === '' && $city === '' && $state === '' && $postcode === '') {
				return '';
			}

			$line1 = $a1;
			if ($a2 !== '') {
				$line1 = ($line1 !== '') ? $line1 . ', ' . $a2 : $a2;
			}

			$region_parts = array_filter(array($city, $state, $postcode), function ($v) { return $v !== ''; });
			$line2        = implode(', ', $region_parts);

			$out = trim($line1);
			if ($line2 !== '') {
				$out .= ($out !== '' ? "\n" : '') . $line2;
			}

			return $out;
		}

		public function build_order_data($order, $settings, $store_name, $formatted_address, $paper_width, $store_logo_url = '', $incl_tax = false) {
			$currency        = $order->get_currency();
			$items           = array();
			$subtotal_amount = (float) $order->get_subtotal();

			foreach ($order->get_items() as $item) {
				$qty        = $item->get_quantity();
				$line_total = $item->get_total() + ($incl_tax ? $item->get_total_tax() : 0);
				$unit_price = $qty > 0 ? ($line_total / $qty) : $line_total;
				$product    = $item->get_product();
				$sku        = ($settings['show_sku'] === 'yes' && $product) ? $product->get_sku() : '';

				$variant_html = wc_display_item_meta($item, array(
					'before'    => '',
					'after'     => '',
					'separator' => '<br>',
					'echo'      => false,
				));
				$variant_text = trim(html_entity_decode(wp_strip_all_tags(str_replace('<br>', "\n", $variant_html)), ENT_QUOTES, 'UTF-8'));

				$items[] = array(
					'name'         => $item->get_name(),
					'qty'          => (int) $qty,
					'unitPrice'    => $this->plain_price($unit_price, $currency),
					'lineTotal'    => $this->plain_price($line_total, $currency),
					'sku'          => $sku,
					'variants'     => $variant_text,
					'variantsHtml' => $variant_html,
				);

				if ($incl_tax) {
					$subtotal_amount += (float) $item->get_total_tax();
				}
			}

			$fees = array();
			foreach ($order->get_fees() as $fee) {
				$fee_amount = $fee->get_total() + ($incl_tax ? $fee->get_total_tax() : 0);
				$fees[]     = array(
					'name'   => $fee->get_name(),
					'amount' => $this->plain_price($fee_amount, $currency),
				);
			}

			$customer = null;
			if ($settings['show_customer'] === 'yes') {
				$customer = array(
					'name'    => $order->get_formatted_billing_full_name(),
					'phone'   => $order->get_billing_phone(),
					'address' => $this->build_compact_address($order),
				);
			}

			$shipping_amount = $order->get_shipping_total() + ($incl_tax ? $order->get_shipping_tax() : 0);

			return array(
				'storeName'     => $store_name,
				'address'       => $formatted_address,
				'phone'         => $settings['store_phone'],
				'headerNote'    => $settings['header_note'],
				'logoUrl'       => ($settings['show_logo'] === 'yes' && $store_logo_url) ? $store_logo_url : '',
				'orderNumber'   => $order->get_order_number(),
				'date'          => wc_format_datetime($order->get_date_created()),
				'status'        => wc_get_order_status_name($order->get_status()),
				'paymentMethod' => ($settings['show_payment'] === 'yes') ? $order->get_payment_method_title() : '',
				'customer'      => $customer,
				'items'         => $items,
				'fees'          => $fees,
				'subtotal'      => $this->plain_price($subtotal_amount, $currency),
				'shipping'      => ((float) $order->get_shipping_total() > 0) ? $this->plain_price($shipping_amount, $currency) : '',
				'tax'           => (!$incl_tax && (float) $order->get_total_tax() > 0) ? $this->plain_price($order->get_total_tax(), $currency) : '',
				'discount'      => ((float) $order->get_discount_total() > 0) ? $this->plain_price($order->get_discount_total(), $currency) : '',
				'total'         => html_entity_decode(wp_strip_all_tags($order->get_formatted_order_total()), ENT_QUOTES, 'UTF-8'),
				'refunded'      => ((float) $order->get_total_refunded() > 0) ? $this->plain_price($order->get_total_refunded(), $currency) : '',
				'netPaid'       => ((float) $order->get_total_refunded() > 0) ? $this->plain_price($order->get_total() - $order->get_total_refunded(), $currency) : '',
				'customerNote'  => $order->get_customer_note(),
				'footer'        => $settings['footer_text'],
				'paperWidth'    => $paper_width,
			);
		}

		public function get_sample_order_data($settings, $store_name, $formatted_address, $paper_width, $store_logo_url = '') {
			$currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD';
			$price    = function ($amount) use ($currency) {
				if (function_exists('wc_price')) {
					return $this->plain_price($amount, $currency);
				}
				return number_format($amount, 2);
			};

			$items = array(
				array('name' => 'Premium Widget',          'qty' => 2, 'unitPrice' => $price(9.99),  'lineTotal' => $price(19.98), 'sku' => 'WID-001', 'variants' => "Color: Red\nSize: Large", 'variantsHtml' => 'Color: Red<br>Size: Large'),
				array('name' => 'Standard Bundle',         'qty' => 1, 'unitPrice' => $price(14.50), 'lineTotal' => $price(14.50), 'sku' => 'BUN-002', 'variants' => '',                       'variantsHtml' => ''),
				array('name' => 'Sample Accessory',        'qty' => 3, 'unitPrice' => $price(1.99),  'lineTotal' => $price(5.97),  'sku' => 'ACC-003', 'variants' => '',                       'variantsHtml' => ''),
				array('name' => 'Long Product Name That Tests Wrapping On 58mm Paper', 'qty' => 1, 'unitPrice' => $price(4.00), 'lineTotal' => $price(4.00), 'sku' => '', 'variants' => '', 'variantsHtml' => ''),
			);

			$subtotal = 19.98 + 14.50 + 5.97 + 4.00;
			$shipping = 3.50;
			$tax      = 2.20;
			$discount = 1.00;
			$fee      = 0.50;
			$total    = $subtotal + $shipping + $tax + $fee - $discount;

			return array(
				'storeName'     => $store_name,
				'address'       => $formatted_address,
				'phone'         => $settings['store_phone'],
				'headerNote'    => $settings['header_note'],
				'logoUrl'       => ($settings['show_logo'] === 'yes' && $store_logo_url) ? $store_logo_url : '',
				'orderNumber'   => 'SAMPLE-' . str_pad((string) wp_rand(1000, 9999), 4, '0', STR_PAD_LEFT),
				'date'          => function_exists('wp_date') ? wp_date(get_option('date_format') . ' ' . get_option('time_format')) : date('Y-m-d H:i'),
				'status'        => __('Sample', 'wc-thermal-print-invoice'),
				'paymentMethod' => __('Cash', 'wc-thermal-print-invoice'),
				'customer'      => array(
					'name'    => 'Jane Sample',
					'phone'   => '+1-555-0123',
					'address' => "12 Lamaha Street\nGeorgetown, Demerara",
				),
				'items'         => $items,
				'fees'          => array(
					array('name' => 'Service Fee', 'amount' => $price($fee)),
				),
				'subtotal'      => $price($subtotal),
				'shipping'      => $price($shipping),
				'tax'           => $price($tax),
				'discount'      => $price($discount),
				'total'         => $price($total),
				'refunded'      => '',
				'netPaid'       => '',
				'customerNote'  => __('This is a sample receipt for verifying your printer settings. No real order was placed.', 'wc-thermal-print-invoice'),
				'footer'        => $settings['footer_text'],
				'paperWidth'    => $paper_width,
			);
		}

		public function render_receipt_page() {
			$is_sample  = isset($_GET['sample']) && $_GET['sample'] === '1';
			$order      = null;
			$order_id   = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;

			if ($is_sample) {
				if (!current_user_can('manage_woocommerce')) {
					wp_die(esc_html__('Sample receipts are only available to shop managers.', 'wc-thermal-print-invoice'));
				}
			} else {
				if (!$order_id) {
					wp_die(esc_html__('Invalid order ID.', 'wc-thermal-print-invoice'));
				}

				$token = isset($_GET['wc_tpi_token']) ? sanitize_text_field(wp_unslash($_GET['wc_tpi_token'])) : '';
				if (!$this->verify_token($token, $order_id)) {
					wp_die(esc_html__('Security check failed or link expired. Please re-open the receipt from the order screen.', 'wc-thermal-print-invoice'));
				}

				$order = wc_get_order($order_id);

				if (!$order) {
					wp_die(esc_html__('Order not found.', 'wc-thermal-print-invoice'));
				}

				if (!$this->can_view_order_receipt($order)) {
					wp_die(esc_html__('You do not have permission to view this receipt.', 'wc-thermal-print-invoice'));
				}
			}

			$is_preview = isset($_GET['preview']) && $_GET['preview'] === '1';

			$settings    = $this->get_settings();
			$paper_width = ($settings['paper_width'] === '58') ? '58mm' : '80mm';
			$incl_tax    = ('incl' === get_option('woocommerce_tax_display_cart', 'excl'));

			$store_name      = !empty($settings['store_name_override']) ? $settings['store_name_override'] : get_bloginfo('name');
			$store_logo_id   = get_theme_mod('custom_logo');
			$store_logo_url  = $store_logo_id ? wp_get_attachment_image_url($store_logo_id, 'full') : '';
			$store_address_1 = get_option('woocommerce_store_address');
			$store_address_2 = get_option('woocommerce_store_address_2');
			$store_city      = get_option('woocommerce_store_city');
			$store_postcode  = get_option('woocommerce_store_postcode');
			$store_country   = get_option('woocommerce_default_country');

			$store_country_name = $store_country;
			if (function_exists('WC') && WC()->countries) {
				$country_parts = explode(':', (string) $store_country, 2);
				$country_code  = $country_parts[0];
				$countries     = WC()->countries->get_countries();
				if (isset($countries[$country_code])) {
					$store_country_name = $countries[$country_code];
				}
			}

			$formatted_address = trim(implode(', ', array_filter(array(
				$store_address_1,
				$store_address_2,
				trim($store_city . ' ' . $store_postcode),
				$store_country_name,
			))));

			if ($is_sample) {
				$order_data = $this->get_sample_order_data($settings, $store_name, $formatted_address, $paper_width, $store_logo_url);
			} else {
				$order_data = $this->build_order_data($order, $settings, $store_name, $formatted_address, $paper_width, $store_logo_url, $incl_tax);
			}

			nocache_headers();
			if (!headers_sent()) {
				header('Content-Type: text/html; charset=utf-8');
				header('Referrer-Policy: no-referrer');
				header('X-Robots-Tag: noindex, nofollow, noarchive');
				header('X-Content-Type-Options: nosniff');
			}
			?>
			<!DOCTYPE html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo('charset'); ?>">
				<meta name="viewport" content="width=device-width, initial-scale=1.0">
				<title><?php echo esc_html(sprintf(__('Receipt #%s', 'wc-thermal-print-invoice'), $order_data['orderNumber'])); ?></title>
				<style>
					html, body {
						margin: 0;
						padding: 0;
						background: #e9e9ec;
						color: #000000;
						font-family: 'Consolas', 'Lucida Console', 'Courier New', Courier, monospace;
						font-size: 13px;
						font-weight: 700;
						line-height: 1.25;
						-webkit-print-color-adjust: exact;
						print-color-adjust: exact;
						-webkit-font-smoothing: none;
						text-rendering: geometricPrecision;
					}

					.wc-tpi-screen-toolbar {
						text-align: center;
						padding: 12px;
						border-bottom: 1px solid #c5c5cc;
						background: #f6f6f8;
						position: sticky;
						top: 0;
						z-index: 9;
						font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
						font-weight: normal;
					}

					.wc-tpi-screen-toolbar .wc-tpi-btn {
						display: inline-block;
						padding: 9px 18px;
						margin: 0 4px;
						border: 1px solid #1c1c22;
						background: #fff;
						color: #1c1c22;
						cursor: pointer;
						font-size: 14px;
						font-weight: 600;
						text-decoration: none;
						border-radius: 4px;
					}

					.wc-tpi-screen-toolbar .wc-tpi-btn-primary {
						background: #1c1c22;
						color: #fff;
					}

					.wc-tpi-screen-toolbar .wc-tpi-btn:hover {
						opacity: 0.85;
					}

					.wc-tpi-screen-note {
						display: inline-block;
						margin-left: 10px;
						color: #666;
						font-size: 12px;
						font-style: italic;
					}

					.wc-tpi-status {
						display: inline-block;
						margin-left: 10px;
						font-size: 12px;
						font-weight: 600;
						color: #333;
						min-height: 1em;
					}

					.wc-tpi-status.is-error { color: #b32424; }
					.wc-tpi-status.is-ok { color: #1a7f37; }

					.wc-tpi-receipt {
						width: <?php echo esc_html($paper_width); ?>;
						max-width: <?php echo esc_html($paper_width); ?>;
						margin: 16px auto;
						padding: 4mm 1mm 6mm;
						box-sizing: border-box;
						background: #ffffff;
						box-shadow: 0 0 12px rgba(0, 0, 0, 0.18);
					}

					.wc-tpi-center {
						text-align: center;
					}

					.wc-tpi-store-name {
						font-size: 18px;
						font-weight: 800;
						letter-spacing: 0.3px;
						margin: 3px 0;
					}

					.wc-tpi-bold {
						font-weight: 800;
					}

					.wc-tpi-section-title {
						font-size: 13px;
						font-weight: 800;
						text-transform: uppercase;
						letter-spacing: 0.5px;
						margin-bottom: 2px;
					}

					.wc-tpi-small {
						font-size: 12px;
					}

					.wc-tpi-tiny {
						font-size: 11px;
					}

					.wc-tpi-divider {
						border-top: 2px solid #000;
						margin: 6px 0;
					}

					.wc-tpi-divider-double {
						border-top: 4px double #000;
						margin: 6px 0;
					}

					.wc-tpi-logo {
						max-width: 100%;
						max-height: 90px;
						margin: 0 auto 6px;
						display: block;
						filter: grayscale(1) contrast(1.6);
					}

					.wc-tpi-table {
						width: 100%;
						border-collapse: collapse;
					}

					.wc-tpi-table th,
					.wc-tpi-table td {
						padding: 2px 0;
						vertical-align: top;
						font-weight: 700;
					}

					.wc-tpi-table th {
						text-align: left;
						font-weight: 800;
						border-bottom: 1px solid #000;
						font-size: 12px;
						text-transform: uppercase;
					}

					/* Force visible separation between left label and right amount,
					   even when the print pipeline strips inter-cell padding. */
					.wc-tpi-table .wc-tpi-right {
						padding-left: 8px;
					}

					.wc-tpi-right {
						text-align: right;
						white-space: nowrap;
					}

					.wc-tpi-item-name {
						overflow-wrap: break-word;
						word-break: normal;
						padding-right: 4px;
					}

					.wc-tpi-item-title {
						font-weight: 800;
					}

					.wc-tpi-item-meta {
						font-size: 11px;
						font-weight: 700;
						margin-top: 1px;
					}

					.wc-tpi-meta-line {
						margin: 2px 0;
					}

					.wc-tpi-total-row td {
						padding-top: 5px;
						font-size: 16px;
						font-weight: 900;
						border-top: 2px solid #000;
					}

					.wc-tpi-refund-row td {
						padding-top: 3px;
						font-weight: 800;
					}

					.wc-tpi-net-row td {
						font-weight: 900;
						font-size: 14px;
						border-top: 1px solid #000;
					}

					.wc-tpi-item-variants {
						font-size: 10px;
						font-weight: 700;
						margin-top: 2px;
						padding-left: 4px;
					}

					.wc-tpi-item-variants p {
						margin: 0 0 1px;
					}

					.wc-tpi-barcode {
						text-align: center;
						margin: 6px 0 0;
					}

					.wc-tpi-barcode svg {
						display: block;
						margin: 0 auto;
						width: 90%;
						max-width: 90%;
						height: auto;
						shape-rendering: crispEdges;
					}

					.wc-tpi-barcode-label {
						font-size: 11px;
						font-weight: 700;
						letter-spacing: 1px;
						margin-top: 2px;
					}

					/* Canvas-mode receipt: a single bitmap drawn at printer-native resolution.
					   Replaces the HTML receipt content when print_format = "image" so the
					   OS print pipeline rasters one image instead of laying out HTML.
					   page-break-inside avoids the print pipeline ever slicing the bitmap
					   across two pages (which would print the header twice on a continuous
					   paper roll). */
					.wc-tpi-print-canvas {
						display: block;
						margin: 0 auto;
						width: 100%;
						max-width: 100%;
						height: auto;
						image-rendering: pixelated;
						image-rendering: -moz-crisp-edges;
						image-rendering: crisp-edges;
						page-break-inside: avoid;
						break-inside: avoid;
					}

					.wc-tpi-footer {
						text-align: center;
						margin-top: 8px;
						font-size: 12px;
						font-weight: 700;
					}

					@page {
						/* Continuous-paper height (auto) — receipts are variable length and
						   thermal printers feed continuous paper. A fixed page height (e.g.
						   210 mm) would force the browser to split a longer receipt into
						   multiple pages, which makes the printer print the receipt twice
						   with the header repeated on each page. */
						size: <?php echo esc_html($paper_width); ?> auto;
						margin: 0;
					}

					@media print {
						.wc-tpi-screen-toolbar {
							display: none !important;
						}

						html, body {
							width: <?php echo esc_html($paper_width); ?>;
							margin: 0 !important;
							padding: 0 !important;
							background: #ffffff !important;
						}

						.wc-tpi-receipt {
							width: <?php echo esc_html($paper_width); ?>;
							max-width: <?php echo esc_html($paper_width); ?>;
							margin: 0 !important;
							padding: 1mm 1mm 4mm !important;
							box-shadow: none !important;
						}
					}
				</style>
			</head>
			<body>

				<div class="wc-tpi-screen-toolbar">
					<?php if ($settings['print_engine'] === 'webusb' && !$is_preview) : ?>
						<button type="button" class="wc-tpi-btn" id="wc-tpi-connect"><?php esc_html_e('Connect Printer', 'wc-thermal-print-invoice'); ?></button>
						<button type="button" class="wc-tpi-btn wc-tpi-btn-primary" id="wc-tpi-print-usb" disabled><?php esc_html_e('Print via USB', 'wc-thermal-print-invoice'); ?></button>
						<button type="button" class="wc-tpi-btn" onclick="window.print(); return false;"><?php esc_html_e('Browser Fallback', 'wc-thermal-print-invoice'); ?></button>
					<?php else : ?>
						<a href="#" class="wc-tpi-btn wc-tpi-btn-primary" onclick="window.print(); return false;"><?php esc_html_e('Print Receipt', 'wc-thermal-print-invoice'); ?></a>
					<?php endif; ?>
					<a href="#" class="wc-tpi-btn" onclick="window.close(); return false;"><?php esc_html_e('Close', 'wc-thermal-print-invoice'); ?></a>
					<span class="wc-tpi-status" id="wc-tpi-status"></span>
					<?php if ($is_preview) : ?>
						<span class="wc-tpi-screen-note"><?php esc_html_e('Preview mode — auto-print disabled', 'wc-thermal-print-invoice'); ?></span>
					<?php endif; ?>
				</div>

				<div class="wc-tpi-receipt">
					<div class="wc-tpi-center">
						<?php if (!empty($order_data['logoUrl'])) : ?>
							<img class="wc-tpi-logo" src="<?php echo esc_url($order_data['logoUrl']); ?>" alt="<?php echo esc_attr($order_data['storeName']); ?>">
						<?php endif; ?>

						<div class="wc-tpi-store-name"><?php echo esc_html($order_data['storeName']); ?></div>

						<?php if (!empty($order_data['address'])) : ?>
							<div class="wc-tpi-small"><?php echo esc_html($order_data['address']); ?></div>
						<?php endif; ?>

						<?php if (!empty($order_data['phone'])) : ?>
							<div class="wc-tpi-small"><?php echo esc_html($order_data['phone']); ?></div>
						<?php endif; ?>

						<?php if (!empty($order_data['headerNote'])) : ?>
							<div class="wc-tpi-small" style="margin-top:4px;">
								<?php echo nl2br(esc_html($order_data['headerNote'])); ?>
							</div>
						<?php endif; ?>
					</div>

					<div class="wc-tpi-divider"></div>

					<div class="wc-tpi-small">
						<div class="wc-tpi-meta-line"><span class="wc-tpi-bold"><?php esc_html_e('Order:', 'wc-thermal-print-invoice'); ?></span> #<?php echo esc_html($order_data['orderNumber']); ?></div>
						<div class="wc-tpi-meta-line"><span class="wc-tpi-bold"><?php esc_html_e('Date:', 'wc-thermal-print-invoice'); ?></span> <?php echo esc_html($order_data['date']); ?></div>

						<?php if (!empty($order_data['paymentMethod'])) : ?>
							<div class="wc-tpi-meta-line"><span class="wc-tpi-bold"><?php esc_html_e('Payment:', 'wc-thermal-print-invoice'); ?></span> <?php echo esc_html($order_data['paymentMethod']); ?></div>
						<?php endif; ?>
					</div>

					<?php if (!empty($order_data['customer'])) : ?>
						<div class="wc-tpi-divider"></div>

						<div class="wc-tpi-small">
							<div class="wc-tpi-section-title"><?php esc_html_e('Customer', 'wc-thermal-print-invoice'); ?></div>

							<?php if (!empty($order_data['customer']['name'])) : ?>
								<div><?php echo esc_html($order_data['customer']['name']); ?></div>
							<?php endif; ?>

							<?php if (!empty($order_data['customer']['phone'])) : ?>
								<div><?php echo esc_html($order_data['customer']['phone']); ?></div>
							<?php endif; ?>

							<?php if (!empty($order_data['customer']['address'])) : ?>
								<?php
								// Strict 2-line cap on address — for delivery riders sorting packages.
								$addr_lines = array_slice(array_filter(explode("\n", $order_data['customer']['address'])), 0, 2);
								?>
								<?php foreach ($addr_lines as $addr_line) : ?>
									<div><?php echo esc_html($addr_line); ?></div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<div class="wc-tpi-divider"></div>

					<table class="wc-tpi-table">
						<thead>
							<tr>
								<th><?php esc_html_e('Item', 'wc-thermal-print-invoice'); ?></th>
								<th class="wc-tpi-right"><?php esc_html_e('Total', 'wc-thermal-print-invoice'); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($order_data['items'] as $item) : ?>
								<tr>
									<td class="wc-tpi-item-name">
										<span class="wc-tpi-item-title"><?php echo esc_html($item['name']); ?></span>
										<div class="wc-tpi-item-meta">
											<?php echo esc_html($item['qty']); ?> &times; <?php echo esc_html($item['unitPrice']); ?>
											<?php if (!empty($item['sku'])) : ?>
												<br><?php esc_html_e('SKU:', 'wc-thermal-print-invoice'); ?> <?php echo esc_html($item['sku']); ?>
											<?php endif; ?>
											<?php if (!empty($item['variantsHtml'])) : ?>
												<div class="wc-tpi-item-variants"><?php echo wp_kses_post($item['variantsHtml']); ?></div>
											<?php endif; ?>
										</div>
									</td>
									<td class="wc-tpi-right">
										<?php echo esc_html($item['lineTotal']); ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<div class="wc-tpi-divider"></div>

					<table class="wc-tpi-table">
						<tr>
							<td><?php esc_html_e('Subtotal', 'wc-thermal-print-invoice'); ?></td>
							<td class="wc-tpi-right"><?php echo esc_html($order_data['subtotal']); ?></td>
						</tr>

						<?php if (!empty($order_data['shipping'])) : ?>
							<tr>
								<td><?php esc_html_e('Shipping', 'wc-thermal-print-invoice'); ?></td>
								<td class="wc-tpi-right"><?php echo esc_html($order_data['shipping']); ?></td>
							</tr>
						<?php endif; ?>

						<?php if (!empty($order_data['tax'])) : ?>
							<tr>
								<td><?php esc_html_e('Tax', 'wc-thermal-print-invoice'); ?></td>
								<td class="wc-tpi-right"><?php echo esc_html($order_data['tax']); ?></td>
							</tr>
						<?php endif; ?>

						<?php if (!empty($order_data['discount'])) : ?>
							<tr>
								<td><?php esc_html_e('Discount', 'wc-thermal-print-invoice'); ?></td>
								<td class="wc-tpi-right">-<?php echo esc_html($order_data['discount']); ?></td>
							</tr>
						<?php endif; ?>

						<?php foreach ($order_data['fees'] as $fee) : ?>
							<tr>
								<td><?php echo esc_html($fee['name']); ?></td>
								<td class="wc-tpi-right"><?php echo esc_html($fee['amount']); ?></td>
							</tr>
						<?php endforeach; ?>

						<tr class="wc-tpi-total-row">
							<td><?php esc_html_e('TOTAL', 'wc-thermal-print-invoice'); ?></td>
							<td class="wc-tpi-right"><?php echo esc_html($order_data['total']); ?></td>
						</tr>

						<?php if (!empty($order_data['refunded'])) : ?>
							<tr class="wc-tpi-refund-row">
								<td><?php esc_html_e('Refunded', 'wc-thermal-print-invoice'); ?></td>
								<td class="wc-tpi-right">-<?php echo esc_html($order_data['refunded']); ?></td>
							</tr>
							<tr class="wc-tpi-net-row">
								<td><?php esc_html_e('Net Paid', 'wc-thermal-print-invoice'); ?></td>
								<td class="wc-tpi-right"><?php echo esc_html($order_data['netPaid']); ?></td>
							</tr>
						<?php endif; ?>
					</table>

					<?php if (!empty($order_data['customerNote'])) : ?>
						<div class="wc-tpi-divider"></div>
						<div class="wc-tpi-small">
							<div class="wc-tpi-section-title"><?php esc_html_e('Customer Note', 'wc-thermal-print-invoice'); ?></div>
							<div><?php echo nl2br(esc_html($order_data['customerNote'])); ?></div>
						</div>
					<?php endif; ?>

					<div class="wc-tpi-divider"></div>

					<div class="wc-tpi-footer wc-tpi-small">
						<?php echo nl2br(esc_html($order_data['footer'])); ?>
					</div>

					<div class="wc-tpi-barcode" data-order="<?php echo esc_attr($order_data['orderNumber']); ?>"></div>
				</div>

				<script>
					window.WC_TPI_DATA = <?php echo wp_json_encode($order_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;
					window.WC_TPI_ENGINE = <?php echo wp_json_encode($settings['print_engine'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
					window.WC_TPI_PRINT_FORMAT = <?php echo wp_json_encode($settings['print_format'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
					window.WC_TPI_IS_PREVIEW = <?php echo wp_json_encode((bool) $is_preview); ?>;
				</script>

				<script>
					// HTML-side enhancements: 1-bit dither the logo for crisp thermal print,
					// and render a CODE128 SVG barcode of the order number.
					(function () {
						function ditherLogo() {
							var img = document.querySelector('img.wc-tpi-logo');
							if (!img) { return; }
							if (!img.complete) {
								img.addEventListener('load', ditherLogo);
								img.addEventListener('error', function () {});
								return;
							}
							if (img.naturalWidth === 0) { return; }

							var paperWidth = (window.WC_TPI_DATA && window.WC_TPI_DATA.paperWidth) || '58mm';
							var dotWidth   = paperWidth === '58mm' ? 320 : 480;
							var aspect = img.naturalHeight / img.naturalWidth;
							var w = dotWidth;
							var h = Math.round(w * aspect);
							if (h > 240) { h = 240; w = Math.round(h / aspect); }
							w = Math.max(8, Math.floor(w / 8) * 8);

							var canvas = document.createElement('canvas');
							canvas.width = w;
							canvas.height = h;
							var ctx = canvas.getContext('2d');
							ctx.fillStyle = '#fff';
							ctx.fillRect(0, 0, w, h);
							ctx.drawImage(img, 0, 0, w, h);

							var data;
							try {
								data = ctx.getImageData(0, 0, w, h);
							} catch (e) {
								return; // CORS-tainted; leave original
							}

							var px = data.data;
							var gray = new Float32Array(w * h);
							for (var i = 0; i < w * h; i++) {
								var r = px[i * 4], g = px[i * 4 + 1], b = px[i * 4 + 2], a = px[i * 4 + 3] / 255;
								r = r * a + 255 * (1 - a);
								g = g * a + 255 * (1 - a);
								b = b * a + 255 * (1 - a);
								gray[i] = 0.299 * r + 0.587 * g + 0.114 * b;
							}
							for (var y = 0; y < h; y++) {
								for (var x = 0; x < w; x++) {
									var idx  = y * w + x;
									var oldP = gray[idx];
									var newP = oldP < 128 ? 0 : 255;
									gray[idx] = newP;
									var err = oldP - newP;
									if (x + 1 < w) { gray[idx + 1] += err * 7 / 16; }
									if (y + 1 < h) {
										if (x > 0)     { gray[idx + w - 1] += err * 3 / 16; }
										                 gray[idx + w]     += err * 5 / 16;
										if (x + 1 < w) { gray[idx + w + 1] += err * 1 / 16; }
									}
								}
							}
							for (var j = 0; j < w * h; j++) {
								var v = gray[j];
								px[j * 4] = v; px[j * 4 + 1] = v; px[j * 4 + 2] = v; px[j * 4 + 3] = 255;
							}
							ctx.putImageData(data, 0, 0);

							canvas.className = 'wc-tpi-logo';
							canvas.style.maxHeight = '90px';
							canvas.style.display = 'block';
							canvas.style.margin = '0 auto 6px';
							canvas.style.imageRendering = 'pixelated';
							img.parentNode.replaceChild(canvas, img);
						}

						// CODE128 patterns (values 0..106 inclusive; 106 is the special 13-bit Stop)
						var CODE128_PATTERNS = [
							'11011001100','11001101100','11001100110','10010011000','10010001100',
							'10001001100','10011001000','10011000100','10001100100','11001001000',
							'11001000100','11000100100','10110011100','10011011100','10011001110',
							'10111001100','10011101100','10011100110','11001110010','11001011100',
							'11001001110','11011100100','11001110100','11101101110','11101001100',
							'11100101100','11100100110','11101100100','11100110100','11100110010',
							'11011011000','11011000110','11000110110','10100011000','10001011000',
							'10001000110','10110001000','10001101000','10001100010','11010001000',
							'11000101000','11000100010','10110111000','10110001110','10001101110',
							'10111011000','10111000110','10001110110','11101110110','11010001110',
							'11000101110','11011101000','11011100010','11011101110','11101011000',
							'11101000110','11100010110','11101101000','11101100010','11100011010',
							'11101111010','11001000010','11110001010','10100110000','10100001100',
							'10010110000','10010000110','10000101100','10000100110','10110010000',
							'10110000100','10011010000','10011000010','10000110100','10000110010',
							'11000010010','11001010000','11110111010','11000010100','10001111010',
							'10100111100','10010111100','10010011110','10111100100','10011110100',
							'10011110010','11110100100','11110010100','11110010010','11011011110',
							'11011110110','11110110110','10101111000','10100011110','10001011110',
							'10111101000','10111100010','11110101000','11110100010','10111011110',
							'10111101110','11101011110','11110101110','11010000100','11010010000',
							'11010011100','1100011101011'
						];

						function buildCode128B(text) {
							var startB = 104;
							var values = [startB];
							for (var i = 0; i < text.length; i++) {
								var c = text.charCodeAt(i);
								if (c < 32 || c > 126) { c = 32; }
								values.push(c - 32);
							}
							var sum = startB;
							for (var k = 1; k < values.length; k++) {
								sum += k * values[k];
							}
							values.push(sum % 103);

							var bits = '';
							for (var v = 0; v < values.length; v++) {
								bits += CODE128_PATTERNS[values[v]];
							}
							bits += CODE128_PATTERNS[106];

							var moduleWidth = 2;
							var height = 50;
							var totalWidth = bits.length * moduleWidth;
							var rects = '';
							var x = 0;
							var p = 0;
							while (p < bits.length) {
								var bit = bits.charAt(p);
								var run = 0;
								while (p < bits.length && bits.charAt(p) === bit) { p++; run++; }
								if (bit === '1') {
									rects += '<rect x="' + x + '" y="0" width="' + (run * moduleWidth) + '" height="' + height + '" fill="#000"/>';
								}
								x += run * moduleWidth;
							}
							return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + totalWidth + ' ' + height + '" preserveAspectRatio="xMidYMid meet" style="width:100%;height:' + height + 'px">' + rects + '</svg>';
						}

						function renderBarcode() {
							var holder = document.querySelector('.wc-tpi-barcode');
							if (!holder) { return; }
							var n = holder.getAttribute('data-order') || '';
							if (!n) { return; }
							var labelEl = document.createElement('div');
							labelEl.className = 'wc-tpi-barcode-label';
							labelEl.textContent = '#' + n;
							holder.innerHTML = buildCode128B(n);
							holder.appendChild(labelEl);
						}

						// === Image-mode renderer ====================================================
						// Loads the logo URL and rasterises it to a 1-bit bitmap (Floyd-Steinberg).
						// Identical algorithm to the ESC/POS encoder so HTML and WebUSB modes look
						// the same. Returns a Promise resolving to {width, height, widthBytes, bitmap}.
						function rasterLogoForCanvas(url, paperWidth) {
							return new Promise(function (resolve, reject) {
								// Higher source resolution + contrast boost = crisper logo on print.
								// The receipt canvas is supersampled (1024 px / 58 mm), so we raster
								// the logo at 2× the printer's native dot pitch (768 px wide for
								// 58 mm) and let the receipt-canvas downsample take it the rest of
								// the way. Sharper than the old 384 source.
								var maxWidth  = paperWidth === '58mm' ? 768 : 1152;
								var maxHeight = 480;
								var img = new Image();
								img.crossOrigin = 'anonymous';
								img.onload = function () {
									var aspect = img.height / img.width;
									var w = maxWidth;
									var h = Math.round(w * aspect);
									if (h > maxHeight) { h = maxHeight; w = Math.round(h / aspect); }
									w = Math.max(8, Math.floor(w / 8) * 8);

									var canvas = document.createElement('canvas');
									canvas.width = w;
									canvas.height = h;
									var ctx = canvas.getContext('2d');
									ctx.fillStyle = '#fff';
									ctx.fillRect(0, 0, w, h);
									// imageSmoothingQuality high gives cleaner downsamples of the
									// source PNG before we threshold to 1-bit.
									if ('imageSmoothingQuality' in ctx) { ctx.imageSmoothingQuality = 'high'; }
									ctx.drawImage(img, 0, 0, w, h);

									var data;
									try { data = ctx.getImageData(0, 0, w, h); }
									catch (e) { reject(new Error('Logo cross-origin without CORS')); return; }

									var px = data.data;
									var gray = new Float32Array(w * h);
									for (var i = 0; i < w * h; i++) {
										var r = px[i*4], g = px[i*4+1], b = px[i*4+2], a = px[i*4+3] / 255;
										r = r * a + 255 * (1 - a);
										g = g * a + 255 * (1 - a);
										b = b * a + 255 * (1 - a);
										gray[i] = 0.299 * r + 0.587 * g + 0.114 * b;
									}
									// Contrast boost (1.6×) before dithering. Pulls dark pixels
									// closer to pure black and light pixels closer to pure white,
									// so thermal print shows solid strokes instead of grey stipple.
									for (var ci = 0; ci < w * h; ci++) {
										var v = (gray[ci] - 128) * 1.6 + 128;
										gray[ci] = v < 0 ? 0 : (v > 255 ? 255 : v);
									}
									for (var y = 0; y < h; y++) {
										for (var x = 0; x < w; x++) {
											var idx = y * w + x, oldP = gray[idx];
											var newP = oldP < 128 ? 0 : 255;
											gray[idx] = newP;
											var err = oldP - newP;
											if (x + 1 < w) { gray[idx + 1] += err * 7 / 16; }
											if (y + 1 < h) {
												if (x > 0)     { gray[idx + w - 1] += err * 3 / 16; }
												                 gray[idx + w]     += err * 5 / 16;
												if (x + 1 < w) { gray[idx + w + 1] += err * 1 / 16; }
											}
										}
									}
									var widthBytes = w / 8;
									var bitmap = new Uint8Array(widthBytes * h);
									for (var yi = 0; yi < h; yi++) {
										for (var xi = 0; xi < w; xi++) {
											if (gray[yi * w + xi] === 0) {
												bitmap[yi * widthBytes + (xi >> 3)] |= (1 << (7 - (xi & 7)));
											}
										}
									}
									resolve({ width: w, height: h, widthBytes: widthBytes, bitmap: bitmap });
								};
								img.onerror = function () { reject(new Error('Logo failed to load')); };
								img.src = url;
							});
						}

						// Draws the entire receipt onto a single canvas at printer-native pixel
						// density. The OS print pipeline then rasters this canvas as one image
						// instead of laying out HTML — guarantees the print matches the preview.
						function renderReceiptCanvas(data, logoBitmap) {
							var paperWidth = data.paperWidth || '58mm';
							// Canvas resolution kept at 1024 (58mm) so each canvas pixel maps to
							// ~0.057 mm on print — bigger pixels = bigger glyphs at the same px
							// font size. (Doubling canvas resolution AND fonts keeps print size
							// the same — counter-intuitive. The fix is bigger fonts at same res.)
							var canvasW    = paperWidth === '58mm' ? 1024 : 1408;
							var pad        = 14;
							var contentW   = canvasW - 2 * pad;

							// Compact receipt scale — supermarket-thermal sizes that fit a
							// single order onto a small staple-on-package strip:
							//   body ~3 mm, store name ~5 mm, TOTAL row ~6 mm.
							// Same design language (bold sans / Arial Black headlines), just
							// dialled down ~40 % from the previous big-screen scale.
							var FONT_BODY    = 'bold 60px "Helvetica Neue", Helvetica, Arial, sans-serif';
							var FONT_SECTION = 'bold 70px "Arial Black", "Helvetica Neue", Helvetica, sans-serif';
							var FONT_SMALL   = 'bold 50px "Helvetica Neue", Helvetica, Arial, sans-serif';
							var FONT_TINY    = 'bold 42px "Helvetica Neue", Helvetica, Arial, sans-serif';
							var FONT_STORE   = 'bold 88px "Arial Black", "Helvetica Neue", Helvetica, sans-serif';
							var FONT_TOTAL   = 'bold 110px "Arial Black", "Helvetica Neue", Helvetica, sans-serif';
							var FONT_NET     = 'bold 88px "Arial Black", "Helvetica Neue", Helvetica, sans-serif';

							var LH_BODY    = 80;
							var LH_SECTION = 92;
							var LH_SMALL   = 66;
							var LH_TINY    = 56;
							var LH_STORE   = 112;
							var LH_TOTAL   = 144;
							var LH_NET     = 116;

							var measure = document.createElement('canvas').getContext('2d');

							function wrap(text, font, max) {
								if (!text) { return []; }
								measure.font = font;
								var lines = [];
								String(text).split(/\n/).forEach(function (paragraph) {
									if (!paragraph) { lines.push(''); return; }
									var words = paragraph.split(/\s+/);
									var current = '';
									for (var i = 0; i < words.length; i++) {
										var word = words[i];
										var test = current ? current + ' ' + word : word;
										if (measure.measureText(test).width <= max) {
											current = test;
										} else {
											if (current) { lines.push(current); current = ''; }
											if (measure.measureText(word).width > max) {
												var part = '';
												for (var c = 0; c < word.length; c++) {
													var t = part + word.charAt(c);
													if (measure.measureText(t).width <= max) {
														part = t;
													} else {
														if (part) { lines.push(part); }
														part = word.charAt(c);
													}
												}
												current = part;
											} else {
												current = word;
											}
										}
									}
									if (current) { lines.push(current); }
								});
								return lines;
							}

							var ops = [];
							var y = pad;

							function pushText(text, font, x, align) {
								ops.push({ kind: 'text', text: text, font: font, x: x, y: y, align: align || 'left' });
							}
							function addCentered(text, font, lh) {
								wrap(text, font, contentW).forEach(function (l) {
									pushText(l, font, canvasW / 2, 'center'); y += lh;
								});
							}
							function addLeft(text, font, lh, indent) {
								indent = indent || 0;
								wrap(text, font, contentW - indent).forEach(function (l) {
									pushText(l, font, pad + indent, 'left'); y += lh;
								});
							}
							function addTwoCol(left, right, leftFont, rightFont, lh) {
								var gap = 22;
								measure.font = leftFont;
								var leftFullW = measure.measureText(left || '').width;
								measure.font = rightFont;
								var rW = right ? measure.measureText(right).width : 0;

								// Case 1: both fit on one line as-is. Render them side-by-side.
								if (!right || leftFullW + rW + gap <= contentW) {
									pushText(left, leftFont, pad, 'left');
									if (right) {
										pushText(right, rightFont, canvasW - pad, 'right');
									}
									y += lh;
									return;
								}

								// Case 2: left fits on its own line but not alongside the amount
								// (e.g. "TOTAL" + "$5,400" at the big TOTAL font). DON'T break the
								// label mid-word — stack instead: label on top, amount right-aligned
								// below.
								if (leftFullW <= contentW) {
									pushText(left, leftFont, pad, 'left');
									y += lh;
									pushText(right, rightFont, canvasW - pad, 'right');
									y += lh;
									return;
								}

								// Case 3: left itself is too wide for one line (long product name).
								// Wrap it; put the amount on the same line as the first wrapped row.
								var leftMax = contentW - rW - gap;
								var leftLines = wrap(left, leftFont, leftMax);
								if (leftLines.length === 0) { leftLines = ['']; }
								leftLines.forEach(function (line, i) {
									pushText(line, leftFont, pad, 'left');
									if (i === 0 && right) {
										pushText(right, rightFont, canvasW - pad, 'right');
									}
									y += lh;
								});
							}
							function addHr(thickness) {
								thickness = thickness || 5;
								y += 10;
								ops.push({ kind: 'line', x: pad, y: y, w: contentW, h: thickness });
								y += thickness + 12;
							}
							function addLogo() {
								if (!logoBitmap) { return; }
								var lw = logoBitmap.width, lh = logoBitmap.height;
								// Compact logo: up to 80 % of content width or 440 canvas px
								// (~25 mm) tall, with up to 2.5× upscale of small source images.
								var scale = Math.min((contentW * 0.8) / lw, 440 / lh, 2.5);
								var dw = Math.round(lw * scale), dh = Math.round(lh * scale);
								ops.push({ kind: 'logo', bitmap: logoBitmap, x: (canvasW - dw) / 2, y: y, w: dw, h: dh });
								y += dh + 16;
							}
							function addBarcode(text) {
								if (!text) { return; }
								var startB = 104;
								var values = [startB];
								for (var i = 0; i < text.length; i++) {
									var c = text.charCodeAt(i);
									if (c < 32 || c > 126) { c = 32; }
									values.push(c - 32);
								}
								var sum = startB;
								for (var k = 1; k < values.length; k++) { sum += k * values[k]; }
								values.push(sum % 103);
								var bits = '';
								for (var v = 0; v < values.length; v++) { bits += CODE128_PATTERNS[values[v]]; }
								bits += CODE128_PATTERNS[106];

								var maxBC = contentW * 0.94;
								var moduleW = Math.max(4, Math.floor(maxBC / bits.length));
								var totalW = moduleW * bits.length;
								var height = 170;
								y += 12;
								ops.push({ kind: 'barcode', x: (canvasW - totalW) / 2, y: y, bits: bits, mw: moduleW, h: height });
								y += height + 12;
								addCentered('#' + text, FONT_TINY, LH_TINY);
							}

							// === Build the receipt ===
							addLogo();
							if (data.storeName)  { addCentered(data.storeName,  FONT_STORE, LH_STORE); }
							if (data.address)    { addCentered(data.address,    FONT_SMALL, LH_SMALL); }
							if (data.phone)      { addCentered(data.phone,      FONT_SMALL, LH_SMALL); }
							if (data.headerNote) { addCentered(data.headerNote, FONT_SMALL, LH_SMALL); }
							addHr();

							addLeft('Order:   #' + data.orderNumber, FONT_BODY, LH_BODY);
							addLeft('Date:    ' + data.date, FONT_BODY, LH_BODY);
							if (data.paymentMethod) { addLeft('Payment: ' + data.paymentMethod, FONT_BODY, LH_BODY); }

							if (data.customer) {
								addHr();
								pushText('CUSTOMER', FONT_SECTION, pad, 'left'); y += LH_SECTION;
								if (data.customer.name)  { addLeft(data.customer.name,  FONT_BODY, LH_BODY); }
								if (data.customer.phone) { addLeft(data.customer.phone, FONT_BODY, LH_BODY); }
								if (data.customer.address) {
									// Strict 2-line address — packs source lines through the
									// font wrapper, then truncates to 2 visual lines so a long
									// city name can't push it onto a 3rd line.
									var addrSrc = String(data.customer.address).split('\n');
									var addrOut = [];
									for (var ai = 0; ai < addrSrc.length && addrOut.length < 2; ai++) {
										var wrapped = wrap(addrSrc[ai], FONT_BODY, contentW);
										for (var aj = 0; aj < wrapped.length && addrOut.length < 2; aj++) {
											addrOut.push(wrapped[aj]);
										}
									}
									addrOut.forEach(function (line) {
										pushText(line, FONT_BODY, pad, 'left');
										y += LH_BODY;
									});
								}
							}

							addHr();
							addTwoCol('ITEM', 'TOTAL', FONT_SECTION, FONT_SECTION, LH_SECTION);
							addHr(1);

							(data.items || []).forEach(function (item) {
								addTwoCol(item.name || '', item.lineTotal || '', FONT_BODY, FONT_BODY, LH_BODY);
								addLeft(item.qty + ' × ' + item.unitPrice, FONT_TINY, LH_TINY, 18);
								if (item.sku)      { addLeft('SKU: ' + item.sku, FONT_TINY, LH_TINY, 18); }
								if (item.variants) { addLeft(item.variants, FONT_TINY, LH_TINY, 18); }
								y += 14;
							});

							addHr();
							addTwoCol('Subtotal', data.subtotal || '', FONT_BODY, FONT_BODY, LH_BODY);
							if (data.shipping) { addTwoCol('Shipping', data.shipping, FONT_BODY, FONT_BODY, LH_BODY); }
							if (data.tax)      { addTwoCol('Tax',      data.tax,      FONT_BODY, FONT_BODY, LH_BODY); }
							if (data.discount) { addTwoCol('Discount', '-' + data.discount, FONT_BODY, FONT_BODY, LH_BODY); }
							(data.fees || []).forEach(function (fee) {
								addTwoCol(fee.name, fee.amount, FONT_BODY, FONT_BODY, LH_BODY);
							});
							addHr();
							addTwoCol('TOTAL', data.total || '', FONT_TOTAL, FONT_TOTAL, LH_TOTAL);
							if (data.refunded) {
								addTwoCol('Refunded', '-' + data.refunded, FONT_BODY, FONT_BODY, LH_BODY);
								addTwoCol('Net Paid', data.netPaid, FONT_NET, FONT_NET, LH_NET);
							}

							if (data.customerNote) {
								addHr();
								pushText('CUSTOMER NOTE', FONT_SECTION, pad, 'left'); y += LH_SECTION;
								addLeft(data.customerNote, FONT_BODY, LH_BODY);
							}

							addHr();
							if (data.footer) { addCentered(data.footer, FONT_BODY, LH_BODY); }

							addBarcode(String(data.orderNumber || ''));

							// === Render to canvas ===
							var canvasH = y + pad;
							var canvas = document.createElement('canvas');
							canvas.width = canvasW;
							canvas.height = canvasH;
							var ctx = canvas.getContext('2d');
							ctx.fillStyle = '#fff';
							ctx.fillRect(0, 0, canvasW, canvasH);
							ctx.fillStyle = '#000';
							ctx.textBaseline = 'top';
							ctx.imageSmoothingEnabled = false;

							ops.forEach(function (op) {
								if (op.kind === 'text') {
									ctx.font = op.font;
									ctx.fillStyle = '#000';
									var w = ctx.measureText(op.text).width;
									var x;
									if (op.align === 'center')      { x = op.x - w / 2; }
									else if (op.align === 'right')  { x = op.x - w; }
									else                             { x = op.x; }
									ctx.fillText(op.text, x, op.y);
								} else if (op.kind === 'line') {
									ctx.fillStyle = '#000';
									ctx.fillRect(op.x, op.y, op.w, op.h);
								} else if (op.kind === 'logo') {
									var bm = op.bitmap;
									var lw = bm.width, lh = bm.height;
									var imgD = ctx.createImageData(lw, lh);
									var pxD = imgD.data;
									for (var by = 0; by < lh; by++) {
										for (var bx = 0; bx < lw; bx++) {
											var byteIdx = by * bm.widthBytes + (bx >> 3);
											var bit = (bm.bitmap[byteIdx] >> (7 - (bx & 7))) & 1;
											var pIdx = (by * lw + bx) * 4;
											var v = bit ? 0 : 255;
											pxD[pIdx] = v; pxD[pIdx + 1] = v; pxD[pIdx + 2] = v; pxD[pIdx + 3] = 255;
										}
									}
									var temp = document.createElement('canvas');
									temp.width = lw;
									temp.height = lh;
									temp.getContext('2d').putImageData(imgD, 0, 0);
									ctx.drawImage(temp, 0, 0, lw, lh, op.x, op.y, op.w, op.h);
								} else if (op.kind === 'barcode') {
									ctx.fillStyle = '#000';
									var bcx = op.x;
									var p = 0;
									while (p < op.bits.length) {
										var bit = op.bits.charAt(p);
										var run = 0;
										while (p < op.bits.length && op.bits.charAt(p) === bit) { p++; run++; }
										if (bit === '1') { ctx.fillRect(bcx, op.y, run * op.mw, op.h); }
										bcx += run * op.mw;
									}
								}
							});

							return canvas;
						}

						// Promise resolved when the canvas is in the DOM (or immediately if html mode).
						// Auto-print awaits this so it doesn't fire before the canvas is rendered.
						var canvasReadyResolve;
						window.WC_TPI_canvasReadyPromise = new Promise(function (resolve) { canvasReadyResolve = resolve; });

						async function applyImageMode() {
							if (!window.WC_TPI_DATA) { canvasReadyResolve(); return; }
							try {
								var data = window.WC_TPI_DATA;
								var logoBitmap = null;
								if (data.logoUrl) {
									try { logoBitmap = await rasterLogoForCanvas(data.logoUrl, data.paperWidth); }
									catch (e) { /* skip logo on CORS / load fail */ }
								}
								if (document.fonts && document.fonts.ready) {
									try { await document.fonts.ready; } catch (e) {}
								}
								var canvas = renderReceiptCanvas(data, logoBitmap);

								// === KEY FIX: dynamic @page sized exactly to the canvas ===
								// Without this, the print pipeline assumes the page is whatever
								// the dialog says (e.g. 58×210 mm). If the canvas is taller than
								// that, the browser splits it across multiple pages — and each
								// page re-renders the layout from the top, so the receipt
								// appears to print twice with the header repeated.
								//
								// We compute the canvas's true height in millimetres and write
								// a stylesheet that pins @page to those exact dimensions, so the
								// print system knows the page is exactly content-sized and never
								// has reason to split it.
								var paperWidthMm  = data.paperWidth === '58mm' ? 58 : 80;
								var pageHeightMm  = Math.ceil((canvas.height / canvas.width) * paperWidthMm) + 2;
								var existing = document.getElementById('wc-tpi-dynamic-page');
								if (existing && existing.parentNode) { existing.parentNode.removeChild(existing); }
								var pageStyle = document.createElement('style');
								pageStyle.id = 'wc-tpi-dynamic-page';
								pageStyle.appendChild(document.createTextNode(
									'@page { size: ' + paperWidthMm + 'mm ' + pageHeightMm + 'mm !important; margin: 0 !important; }' +
									'@media print {' +
									'  html, body { width: ' + paperWidthMm + 'mm !important; height: auto !important; min-height: 0 !important; max-height: none !important; margin: 0 !important; padding: 0 !important; background: #fff !important; }' +
									'  .wc-tpi-receipt { width: ' + paperWidthMm + 'mm !important; max-width: ' + paperWidthMm + 'mm !important; padding: 0 !important; margin: 0 !important; box-shadow: none !important; page-break-inside: avoid !important; break-inside: avoid !important; page-break-after: avoid !important; break-after: avoid !important; }' +
									'  .wc-tpi-print-canvas { display: block !important; width: ' + paperWidthMm + 'mm !important; height: auto !important; max-width: ' + paperWidthMm + 'mm !important; max-height: ' + pageHeightMm + 'mm !important; margin: 0 !important; padding: 0 !important; page-break-inside: avoid !important; break-inside: avoid !important; page-break-after: avoid !important; break-after: avoid !important; }' +
									'}'
								));
								document.head.appendChild(pageStyle);

								// Convert the canvas to a PNG <img>. Print pipelines treat <img>
								// elements as atomic for pagination — they don't slice them across
								// pages the way they slice tall <canvas> elements.
								var img = document.createElement('img');
								img.className = 'wc-tpi-print-canvas';
								img.alt = '';
								img.src = canvas.toDataURL('image/png');

								var receipt = document.querySelector('.wc-tpi-receipt');
								if (receipt) {
									receipt.innerHTML = '';
									receipt.appendChild(img);
								}

								// Wait for the data-URL <img> to fully decode before signalling
								// canvas-ready, otherwise auto-print can fire on a blank image.
								if (!img.complete) {
									await new Promise(function (resolve) {
										img.addEventListener('load', resolve);
										img.addEventListener('error', resolve);
									});
								}
							} catch (err) {
								// Render failed (canvas API quirk, OOM, etc) — keep HTML fallback.
								console.warn('wc-tpi: image mode render failed, falling back to HTML', err);
							}
							canvasReadyResolve();
						}

						function bootstrap() {
							if (window.WC_TPI_PRINT_FORMAT === 'image') {
								applyImageMode();
							} else {
								ditherLogo();
								renderBarcode();
								canvasReadyResolve();
							}
						}

						if (document.readyState === 'loading') {
							document.addEventListener('DOMContentLoaded', bootstrap);
						} else {
							bootstrap();
						}
					})();
				</script>

				<?php if ($settings['auto_print'] === 'yes' && !$is_preview && !$is_sample && $settings['print_engine'] === 'browser') : ?>
					<script>
						(function () {
							var fired = false;
							function fireOnce() {
								if (fired) { return; }
								fired = true;
								requestAnimationFrame(function () {
									requestAnimationFrame(function () {
										window.print();
									});
								});
							}
							var promises = [];
							Array.prototype.forEach.call(document.querySelectorAll('img'), function (img) {
								if (!img.complete) {
									promises.push(new Promise(function (resolve) {
										img.addEventListener('load', resolve);
										img.addEventListener('error', resolve);
									}));
								}
							});
							if (document.fonts && document.fonts.ready) {
								promises.push(document.fonts.ready);
							}
							if (window.WC_TPI_canvasReadyPromise) {
								promises.push(window.WC_TPI_canvasReadyPromise);
							}
							if (promises.length) {
								Promise.all(promises).then(fireOnce);
							}
							window.addEventListener('load', function () {
								// Safety net — fire even if a promise hangs, but give image-mode
								// a longer fuse since it has to raster a bitmap on slow tablets.
								var fuse = (window.WC_TPI_PRINT_FORMAT === 'image') ? 2500 : 800;
								setTimeout(fireOnce, fuse);
							});
						})();
					</script>
				<?php endif; ?>

				<?php if ($settings['print_engine'] === 'webusb') : ?>
					<script>
						(function () {
							var ESC = 0x1B, GS = 0x1D, LF = 0x0A;

							var Cmd = {
								INIT:         [ESC, 0x40],
								LF:           [LF],
								FEED:         function (n) { return [ESC, 0x64, n & 0xFF]; },
								BOLD_ON:      [ESC, 0x45, 0x01],
								BOLD_OFF:     [ESC, 0x45, 0x00],
								ALIGN_LEFT:   [ESC, 0x61, 0x00],
								ALIGN_CENTER: [ESC, 0x61, 0x01],
								ALIGN_RIGHT:  [ESC, 0x61, 0x02],
								CHARSET:      function (n) { return [ESC, 0x74, n & 0xFF]; }, // codepage select
								SIZE:         function (w, h) {
									var byte = (((w - 1) & 0x07) << 4) | ((h - 1) & 0x07);
									return [GS, 0x21, byte];
								},
								CUT_FULL:     [GS, 0x56, 0x00],
								CUT_PARTIAL:  [GS, 0x56, 0x01]
							};

							function pushAll(target, src) {
								for (var i = 0; i < src.length; i++) {
									target.push(src[i]);
								}
							}

							// Unicode codepoint -> CP437 byte. Covers most accented Latin chars,
							// currency (£ ¥ ¢), Spanish punctuation, and common symbols.
							var CP437 = {
								0x00C7:0x80, 0x00FC:0x81, 0x00E9:0x82, 0x00E2:0x83, 0x00E4:0x84, 0x00E0:0x85,
								0x00E5:0x86, 0x00E7:0x87, 0x00EA:0x88, 0x00EB:0x89, 0x00E8:0x8A, 0x00EF:0x8B,
								0x00EE:0x8C, 0x00EC:0x8D, 0x00C4:0x8E, 0x00C5:0x8F, 0x00C9:0x90, 0x00E6:0x91,
								0x00C6:0x92, 0x00F4:0x93, 0x00F6:0x94, 0x00F2:0x95, 0x00FB:0x96, 0x00F9:0x97,
								0x00FF:0x98, 0x00D6:0x99, 0x00DC:0x9A, 0x00A2:0x9B, 0x00A3:0x9C, 0x00A5:0x9D,
								0x20A7:0x9E, 0x0192:0x9F, 0x00E1:0xA0, 0x00ED:0xA1, 0x00F3:0xA2, 0x00FA:0xA3,
								0x00F1:0xA4, 0x00D1:0xA5, 0x00AA:0xA6, 0x00BA:0xA7, 0x00BF:0xA8, 0x2310:0xA9,
								0x00AC:0xAA, 0x00BD:0xAB, 0x00BC:0xAC, 0x00A1:0xAD, 0x00AB:0xAE, 0x00BB:0xAF,
								0x00DF:0xE1, 0x00B5:0xE6, 0x00B1:0xF1, 0x00B0:0xF8, 0x00B7:0xFA,
								// "Smart" Unicode punctuation -> ASCII fallbacks so curly quotes etc print clean
								0x2013:0x2D, 0x2014:0x2D, 0x2018:0x27, 0x2019:0x27, 0x201C:0x22, 0x201D:0x22,
								0x2022:0x2A, 0x2026:0x2E, 0x00A0:0x20
							};

							function encodeText(str) {
								if (!str) { return []; }
								var out = [];
								for (var i = 0; i < str.length; i++) {
									var code = str.charCodeAt(i);
									// Skip a low surrogate (already consumed by its high pair)
									if (code >= 0xDC00 && code <= 0xDFFF) { continue; }
									// Supplementary character (emoji etc) -> '?'
									if (code >= 0xD800 && code <= 0xDBFF) { out.push(0x3F); continue; }
									if (code < 0x80) {
										out.push(code);
									} else if (CP437[code] !== undefined) {
										out.push(CP437[code]);
									} else {
										out.push(0x3F);
									}
								}
								return out;
							}

							function pad(left, right, cols) {
								left = String(left == null ? '' : left);
								right = String(right == null ? '' : right);
								var space = cols - left.length - right.length;
								if (space < 1) {
									return (left + ' ' + right).slice(0, cols);
								}
								return left + new Array(space + 1).join(' ') + right;
							}

							function wrap(text, cols) {
								if (!text) { return []; }
								var lines = [];
								String(text).split(/\r?\n/).forEach(function (paragraph) {
									if (paragraph.length === 0) { lines.push(''); return; }
									for (var i = 0; i < paragraph.length; i += cols) {
										lines.push(paragraph.substr(i, cols));
									}
								});
								return lines;
							}

							// Load an image, scale to printer width, Floyd-Steinberg dither to 1-bit,
							// and pack into a row-major MSB-first bitmap suitable for ESC/POS GS v 0.
							function rasterLogo(url, paperWidth) {
								return new Promise(function (resolve, reject) {
									var maxWidth  = paperWidth === '58mm' ? 384 : 576;
									var maxHeight = 240;
									var img = new Image();
									img.crossOrigin = 'anonymous';
									img.onload = function () {
										var aspect = img.height / img.width;
										var w = maxWidth;
										var h = Math.round(w * aspect);
										if (h > maxHeight) {
											h = maxHeight;
											w = Math.round(h / aspect);
										}
										w = Math.max(8, Math.floor(w / 8) * 8);

										var canvas = document.createElement('canvas');
										canvas.width = w;
										canvas.height = h;
										var ctx = canvas.getContext('2d');
										ctx.fillStyle = '#fff';
										ctx.fillRect(0, 0, w, h);
										ctx.drawImage(img, 0, 0, w, h);

										var imgData;
										try {
											imgData = ctx.getImageData(0, 0, w, h);
										} catch (e) {
											reject(new Error('Logo image is cross-origin without CORS headers.'));
											return;
										}

										var px = imgData.data;
										var gray = new Float32Array(w * h);
										for (var i = 0; i < w * h; i++) {
											var r = px[i * 4], g = px[i * 4 + 1], b = px[i * 4 + 2], a = px[i * 4 + 3] / 255;
											r = r * a + 255 * (1 - a);
											g = g * a + 255 * (1 - a);
											b = b * a + 255 * (1 - a);
											gray[i] = 0.299 * r + 0.587 * g + 0.114 * b;
										}

										// Floyd-Steinberg dither to 1-bit
										for (var y = 0; y < h; y++) {
											for (var x = 0; x < w; x++) {
												var idx  = y * w + x;
												var oldP = gray[idx];
												var newP = oldP < 128 ? 0 : 255;
												gray[idx] = newP;
												var err = oldP - newP;
												if (x + 1 < w) { gray[idx + 1] += err * 7 / 16; }
												if (y + 1 < h) {
													if (x > 0)     { gray[idx + w - 1] += err * 3 / 16; }
													                 gray[idx + w]     += err * 5 / 16;
													if (x + 1 < w) { gray[idx + w + 1] += err * 1 / 16; }
												}
											}
										}

										var widthBytes = w / 8;
										var bitmap = new Uint8Array(widthBytes * h);
										for (var yi = 0; yi < h; yi++) {
											for (var xi = 0; xi < w; xi++) {
												if (gray[yi * w + xi] === 0) {
													bitmap[yi * widthBytes + (xi >> 3)] |= (1 << (7 - (xi & 7)));
												}
											}
										}

										resolve({ width: w, height: h, widthBytes: widthBytes, bitmap: bitmap });
									};
									img.onerror = function () {
										reject(new Error('Logo image failed to load.'));
									};
									img.src = url;
								});
							}

							function buildBytes(data, logoBitmap) {
								var cols = data.paperWidth === '58mm' ? 32 : 48;
								var bytes = [];
								var line = function (s) {
									pushAll(bytes, encodeText(s));
									pushAll(bytes, Cmd.LF);
								};
								var hr = function () { line(new Array(cols + 1).join('-')); };

								pushAll(bytes, Cmd.INIT);
								pushAll(bytes, Cmd.CHARSET(0)); // PC437 USA

								// Logo (rasterised, GS v 0)
								if (logoBitmap) {
									pushAll(bytes, Cmd.ALIGN_CENTER);
									bytes.push(GS, 0x76, 0x30, 0x00);
									bytes.push(logoBitmap.widthBytes & 0xFF, (logoBitmap.widthBytes >> 8) & 0xFF);
									bytes.push(logoBitmap.height & 0xFF, (logoBitmap.height >> 8) & 0xFF);
									for (var li = 0; li < logoBitmap.bitmap.length; li++) {
										bytes.push(logoBitmap.bitmap[li]);
									}
									pushAll(bytes, Cmd.LF);
								}

								// Header
								pushAll(bytes, Cmd.ALIGN_CENTER);
								pushAll(bytes, Cmd.SIZE(2, 2));
								pushAll(bytes, Cmd.BOLD_ON);
								line(data.storeName || '');
								pushAll(bytes, Cmd.SIZE(1, 1));
								pushAll(bytes, Cmd.BOLD_OFF);
								wrap(data.address, cols).forEach(line);
								if (data.phone) { line(data.phone); }
								wrap(data.headerNote, cols).forEach(line);
								pushAll(bytes, Cmd.ALIGN_LEFT);

								hr();
								line('Order:   #' + data.orderNumber);
								line('Date:    ' + data.date);
								if (data.paymentMethod) { line('Payment: ' + data.paymentMethod); }

								if (data.customer) {
									hr();
									pushAll(bytes, Cmd.BOLD_ON); line('CUSTOMER'); pushAll(bytes, Cmd.BOLD_OFF);
									if (data.customer.name)  { line(data.customer.name); }
									if (data.customer.phone) { line(data.customer.phone); }
									if (data.customer.address) {
										// Strict 2-line address cap so delivery riders see exactly
										// where to drop the package without scrolling down a wall of text.
										var addrSrcLines = String(data.customer.address).split('\n');
										var emitted = 0;
										for (var ai = 0; ai < addrSrcLines.length && emitted < 2; ai++) {
											var src = addrSrcLines[ai];
											if (src.length <= cols) {
												line(src); emitted++;
											} else {
												// chunk this source line into cols-width pieces
												for (var bi = 0; bi < src.length && emitted < 2; bi += cols) {
													line(src.substr(bi, cols)); emitted++;
												}
											}
										}
									}
								}

								hr();
								pushAll(bytes, Cmd.BOLD_ON);
								line(pad('ITEM', 'TOTAL', cols));
								pushAll(bytes, Cmd.BOLD_OFF);
								hr();

								(data.items || []).forEach(function (item) {
									pushAll(bytes, Cmd.BOLD_ON);
									wrap(item.name, cols).forEach(line);
									pushAll(bytes, Cmd.BOLD_OFF);
									line(pad(item.qty + ' x ' + item.unitPrice, item.lineTotal, cols));
									if (item.sku)      { line('  SKU: ' + item.sku); }
									if (item.variants) { wrap(item.variants, cols - 2).forEach(function (l) { line('  ' + l); }); }
								});

								hr();
								line(pad('Subtotal', data.subtotal, cols));
								if (data.shipping) { line(pad('Shipping', data.shipping, cols)); }
								if (data.tax)      { line(pad('Tax',      data.tax,      cols)); }
								if (data.discount) { line(pad('Discount', '-' + data.discount, cols)); }
								(data.fees || []).forEach(function (fee) {
									line(pad(fee.name, fee.amount, cols));
								});
								hr();
								pushAll(bytes, Cmd.BOLD_ON);
								pushAll(bytes, Cmd.SIZE(2, 2));
								line(pad('TOTAL', data.total, Math.floor(cols / 2)));
								pushAll(bytes, Cmd.SIZE(1, 1));
								pushAll(bytes, Cmd.BOLD_OFF);
								if (data.refunded) {
									line(pad('Refunded', '-' + data.refunded, cols));
									pushAll(bytes, Cmd.BOLD_ON);
									line(pad('Net Paid', data.netPaid, cols));
									pushAll(bytes, Cmd.BOLD_OFF);
								}

								if (data.customerNote) {
									hr();
									pushAll(bytes, Cmd.BOLD_ON); line('CUSTOMER NOTE'); pushAll(bytes, Cmd.BOLD_OFF);
									wrap(data.customerNote, cols).forEach(line);
								}

								hr();
								pushAll(bytes, Cmd.ALIGN_CENTER);
								wrap(data.footer, cols).forEach(line);

								// CODE128 barcode of the order number (subset B for ASCII)
								var orderStr = String(data.orderNumber == null ? '' : data.orderNumber);
								if (orderStr.length > 0 && orderStr.length < 80) {
									pushAll(bytes, Cmd.LF);
									bytes.push(GS, 0x68, 80);   // barcode height = 80 dots
									bytes.push(GS, 0x77, 2);    // narrow bar width = 2 dots
									bytes.push(GS, 0x48, 2);    // print HRI text below
									var bc = '{B' + orderStr;
									bytes.push(GS, 0x6B, 73, bc.length);
									for (var bi = 0; bi < bc.length; bi++) {
										bytes.push(bc.charCodeAt(bi) & 0xFF);
									}
									pushAll(bytes, Cmd.LF);
								}

								pushAll(bytes, Cmd.FEED(4));
								pushAll(bytes, Cmd.CUT_PARTIAL);

								return new Uint8Array(bytes);
							}

							var connection = null;

							function setStatus(text, kind) {
								var el = document.getElementById('wc-tpi-status');
								if (!el) { return; }
								el.textContent = text || '';
								el.className = 'wc-tpi-status' + (kind ? ' is-' + kind : '');
							}

							async function connectPrinter() {
								if (!navigator.usb) {
									throw new Error('WebUSB unavailable. Use Chrome or Edge over HTTPS.');
								}
								var device = await navigator.usb.requestDevice({
									filters: [{ classCode: 7 }] // USB printer class
								});
								await device.open();
								if (device.configuration === null) {
									await device.selectConfiguration(1);
								}
								var iface = device.configuration.interfaces.find(function (i) {
									return i.alternates[0].endpoints.some(function (e) {
										return e.direction === 'out' && e.type === 'bulk';
									});
								});
								if (!iface) {
									throw new Error('Printer has no bulk OUT endpoint.');
								}
								await device.claimInterface(iface.interfaceNumber);
								connection = { device: device, iface: iface };
								return connection;
							}

							async function sendBytes(bytes) {
								if (!connection) { await connectPrinter(); }
								var alt = connection.iface.alternates[0];
								var out = alt.endpoints.find(function (e) {
									return e.direction === 'out' && e.type === 'bulk';
								});
								// Bulk transfers cap around 64 KB; chunk to be safe
								var chunkSize = 4096;
								for (var offset = 0; offset < bytes.length; offset += chunkSize) {
									var slice = bytes.slice(offset, Math.min(offset + chunkSize, bytes.length));
									await connection.device.transferOut(out.endpointNumber, slice);
								}
							}

							var connectBtn = document.getElementById('wc-tpi-connect');
							var printBtn   = document.getElementById('wc-tpi-print-usb');

							if (connectBtn) {
								connectBtn.addEventListener('click', function () {
									setStatus('Requesting printer...', '');
									connectPrinter().then(function () {
										setStatus('Connected. Ready to print.', 'ok');
										if (printBtn) { printBtn.disabled = false; }
									}).catch(function (err) {
										setStatus(err.message || String(err), 'error');
									});
								});
							}

							if (printBtn) {
								printBtn.addEventListener('click', async function () {
									setStatus('Building receipt...', '');
									try {
										var data = window.WC_TPI_DATA;
										var logoBitmap = null;
										if (data && data.logoUrl) {
											setStatus('Rasterising logo...', '');
											try {
												logoBitmap = await rasterLogo(data.logoUrl, data.paperWidth);
											} catch (logoErr) {
												console.warn('Logo skipped:', logoErr);
												setStatus('Logo skipped: ' + (logoErr.message || logoErr), 'error');
											}
										}
										setStatus('Sending bytes...', '');
										var bytes = buildBytes(data, logoBitmap);
										await sendBytes(bytes);
										setStatus('Printed ' + bytes.length + ' bytes.', 'ok');
									} catch (err) {
										setStatus(err.message || String(err), 'error');
									}
								});
							}
						})();
					</script>
				<?php endif; ?>

			</body>
			</html>
			<?php
			exit;
		}
	}

	new WC_Thermal_Print_Invoice();
}

if (!class_exists('WC_TPI_Updater')) {

	/**
	 * Self-hosted updater that checks GitHub releases.
	 *
	 * Override the repo with: define('WC_TPI_GITHUB_REPO', 'owner/repo');
	 * Disable entirely with: define('WC_TPI_DISABLE_UPDATER', true);
	 *
	 * Best results: tag your release `v2.2.0` (or `2.2.0`), and attach a
	 * release asset that is a zip containing a `wc-thermal-print-invoice/`
	 * directory with the plugin file inside. The zipball fallback works
	 * but installs as a directory plugin even if originally installed as
	 * a single file — clean up the old single-file copy after first update.
	 */
	class WC_TPI_Updater {

		private $plugin_file;
		private $plugin_basename;
		private $plugin_slug;
		private $version;
		private $github_repo;
		private $cache_key;
		private $cache_ttl;

		public function __construct($plugin_file, $version, $github_repo) {
			$this->plugin_file     = $plugin_file;
			$this->plugin_basename = plugin_basename($plugin_file);
			$this->plugin_slug     = basename($this->plugin_basename, '.php');
			$this->version         = $version;
			$this->github_repo     = trim($github_repo, '/');
			$this->cache_key       = 'wc_tpi_release_' . md5($this->github_repo);
			$this->cache_ttl       = 12 * HOUR_IN_SECONDS;

			add_filter('pre_set_site_transient_update_plugins', array($this, 'check_for_update'));
			add_filter('plugins_api', array($this, 'plugin_information'), 20, 3);
			add_filter('upgrader_source_selection', array($this, 'rename_zip_root'), 10, 4);
		}

		private function fetch_latest_release() {
			$cached = get_transient($this->cache_key);
			if ($cached !== false) {
				return is_array($cached) ? $cached : null;
			}

			$url      = 'https://api.github.com/repos/' . $this->github_repo . '/releases/latest';
			$response = wp_remote_get($url, array(
				'timeout' => 12,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'wc-tpi-updater/1.0; ' . home_url(),
				),
			));

			if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
				set_transient($this->cache_key, 'miss', HOUR_IN_SECONDS);
				return null;
			}

			$body = json_decode(wp_remote_retrieve_body($response), true);
			if (!is_array($body) || empty($body['tag_name'])) {
				set_transient($this->cache_key, 'miss', HOUR_IN_SECONDS);
				return null;
			}

			$download = isset($body['zipball_url']) ? $body['zipball_url'] : '';
			if (!empty($body['assets']) && is_array($body['assets'])) {
				foreach ($body['assets'] as $asset) {
					if (isset($asset['name'], $asset['browser_download_url']) && substr($asset['name'], -4) === '.zip') {
						$download = $asset['browser_download_url'];
						break;
					}
				}
			}

			$release = array(
				'version'      => ltrim((string) $body['tag_name'], 'v'),
				'changelog'    => isset($body['body']) ? (string) $body['body'] : '',
				'published_at' => isset($body['published_at']) ? (string) $body['published_at'] : '',
				'package'      => $download,
				'release_url'  => isset($body['html_url']) ? (string) $body['html_url'] : '',
			);

			set_transient($this->cache_key, $release, $this->cache_ttl);
			return $release;
		}

		public function check_for_update($transient) {
			if (!is_object($transient)) {
				return $transient;
			}
			if (empty($transient->checked)) {
				return $transient;
			}
			$release = $this->fetch_latest_release();
			if (!$release || empty($release['version']) || empty($release['package'])) {
				return $transient;
			}
			if (version_compare($release['version'], $this->version, '<=')) {
				return $transient;
			}

			$transient->response[$this->plugin_basename] = (object) array(
				'id'           => $this->plugin_basename,
				'slug'         => $this->plugin_slug,
				'plugin'       => $this->plugin_basename,
				'new_version'  => $release['version'],
				'package'      => $release['package'],
				'url'          => $release['release_url'],
				'tested'       => '6.6',
				'requires'     => '5.8',
				'requires_php' => '7.4',
			);
			return $transient;
		}

		public function plugin_information($result, $action, $args) {
			if ($action !== 'plugin_information') {
				return $result;
			}
			if (empty($args->slug) || $args->slug !== $this->plugin_slug) {
				return $result;
			}
			$release = $this->fetch_latest_release();
			if (!$release) {
				return $result;
			}
			return (object) array(
				'name'          => 'WooCommerce Thermal Print Invoice',
				'slug'          => $this->plugin_slug,
				'version'       => $release['version'],
				'author'        => '<a href="https://revamped.gy">Revamped GY</a>',
				'author_profile'=> 'https://revamped.gy',
				'requires'      => '5.8',
				'tested'        => '6.6',
				'requires_php'  => '7.4',
				'last_updated'  => $release['published_at'],
				'homepage'      => 'https://revamped.gy',
				'download_link' => $release['package'],
				'sections'      => array(
					'description' => 'Thermal receipt printer plugin for WooCommerce. HPOS-compatible, signed-link security, fees / refunds / variations, in-browser logo dithering, CODE128 barcode, sample test prints, and optional WebUSB ESC/POS direct printing.',
					'changelog'   => '<pre style="white-space:pre-wrap">' . esc_html($release['changelog']) . '</pre>',
				),
			);
		}

		public function rename_zip_root($source, $remote_source, $upgrader, $hook_extra = array()) {
			global $wp_filesystem;
			if (!isset($hook_extra['plugin']) || $hook_extra['plugin'] !== $this->plugin_basename) {
				return $source;
			}
			if (!is_object($wp_filesystem)) {
				return $source;
			}
			$expected = trailingslashit(dirname($source)) . $this->plugin_slug;
			if (untrailingslashit($source) === untrailingslashit($expected)) {
				return $source;
			}
			if ($wp_filesystem->exists($expected)) {
				$wp_filesystem->delete($expected, true);
			}
			if ($wp_filesystem->move($source, $expected, true)) {
				return trailingslashit($expected);
			}
			return $source;
		}
	}
}

if (!defined('WC_TPI_DISABLE_UPDATER') || !WC_TPI_DISABLE_UPDATER) {
	$wc_tpi_updater_repo = defined('WC_TPI_GITHUB_REPO') ? WC_TPI_GITHUB_REPO : 'revamped-gy/wc-thermal-print-invoice';

	// Read the version from the plugin header so a header bump alone is enough
	// to roll a new release. Avoids version drift between the header and the
	// updater's comparison value.
	if (!function_exists('get_file_data')) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$wc_tpi_header_data    = get_file_data(__FILE__, array('Version' => 'Version'), 'plugin');
	$wc_tpi_current_version = (!empty($wc_tpi_header_data['Version'])) ? $wc_tpi_header_data['Version'] : '0.0.0';

	new WC_TPI_Updater(__FILE__, $wc_tpi_current_version, $wc_tpi_updater_repo);
}
