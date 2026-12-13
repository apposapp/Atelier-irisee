<?php
/**
 * "Refresh" in the WordPress admin bar (on the site and in the dashboard): empties the caches and loads the page fresh.
 *
 * For browsers where a forced reload is hard (Safari): one click
 * 1. empties LiteSpeed's page cache on the server,
 * 2. asks the browser for the page's stylesheets and scripts again (its own stored copies are replaced) and empties
 *    any Cache Storage,
 * 3. loads the page again at an address with ?aimp_fresh=…, so it never comes from the back/forward cache; that load
 *    is never cached, and the address bar drops the extra part again.
 *
 * @package AtelierIriseeMasterPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIMP_Refresh {

	const ARG = 'aimp_fresh';

	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 81 );
		add_action( 'wp_ajax_aimp_refresh', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_footer', array( __CLASS__, 'script' ), 99 );
		add_action( 'admin_footer', array( __CLASS__, 'script' ), 99 );
		add_action( 'init', array( __CLASS__, 'fresh_load' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'clean_address' ), 0 );
		add_action( 'admin_head', array( __CLASS__, 'clean_address' ), 0 );
	}

	private static function allowed() {
		return is_user_logged_in() && current_user_can( 'edit_posts' );
	}

	/**
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! self::allowed() ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'aimp-refresh',
				'title' => '<span aria-hidden="true">&#10227;</span> ' . esc_html__( 'Refresh', 'atelier-irisee-master-plugin' ),
				'href'  => '#',
				'meta'  => array( 'title' => __( 'Empties the caches and loads this page fresh', 'atelier-irisee-master-plugin' ) ),
			)
		);
	}

	/**
	 * Empty LiteSpeed's page cache.
	 */
	public static function ajax() {
		check_ajax_referer( 'aimp_refresh', 'nonce' );
		if ( ! self::allowed() ) {
			wp_send_json_error( null, 403 );
		}
		do_action( 'litespeed_purge_all' );
		wp_send_json_success();
	}

	private static function is_fresh() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only asks for an uncached load.
		return isset( $_GET[ self::ARG ] ) && is_user_logged_in();
	}

	/**
	 * The fresh load itself: never cached (browser, LiteSpeed).
	 */
	public static function fresh_load() {
		if ( ! self::is_fresh() ) {
			return;
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
		do_action( 'litespeed_control_set_nocache', 'aimp refresh' );
	}

	/**
	 * After the fresh load: the address without ?aimp_fresh, so links and bookmarks stay as they were.
	 */
	public static function clean_address() {
		if ( ! self::is_fresh() ) {
			return;
		}
		echo '<script>(function(){try{var u=new URL(location.href);u.searchParams.delete(' . wp_json_encode( self::ARG ) . ');history.replaceState(history.state,"",u.toString());}catch(e){}})();</script>' . "\n";
	}

	/**
	 * The click: empty the server cache, ask for the stylesheets and scripts again, then load the page fresh.
	 */
	public static function script() {
		if ( ! self::allowed() || ! is_admin_bar_showing() ) {
			return;
		}
		$config = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'aimp_refresh' ),
			'busy'  => __( 'Busy…', 'atelier-irisee-master-plugin' ),
			'arg'   => self::ARG,
		);
		echo '<script>window.aimpRefresh=' . wp_json_encode( $config ) . ';' . self::js() . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON and fixed code.
	}

	/**
	 * @return string The click handler (fixed code).
	 */
	public static function js() {
		return <<<'JS'
(function () {
	var cfg = window.aimpRefresh;
	var link = document.querySelector('#wp-admin-bar-aimp-refresh > .ab-item');
	if (!cfg || !link) {
		return;
	}
	var busy = false;
	link.addEventListener('click', function (e) {
		e.preventDefault();
		if (busy) {
			return;
		}
		busy = true;
		link.textContent = cfg.busy;
		var go = function () {
			var u = new URL(location.href);
			u.searchParams.set(cfg.arg, Date.now().toString(36));
			location.replace(u.toString());
		};
		var body = new FormData();
		body.append('action', 'aimp_refresh');
		body.append('nonce', cfg.nonce);
		var purge = fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store' }).catch(function () {});
		var urls = [].map.call(document.querySelectorAll('link[rel~="stylesheet"][href], script[src]'), function (el) {
			return el.href || el.src;
		}).filter(function (u) {
			try {
				return new URL(u, location.href).origin === location.origin;
			} catch (x) {
				return false;
			}
		});
		var assets = Promise.all(urls.map(function (u) {
			return fetch(u, { cache: 'reload', credentials: 'same-origin' }).catch(function () {});
		}));
		var stores = ('caches' in window) ? caches.keys().then(function (keys) {
			return Promise.all(keys.map(function (k) { return caches.delete(k); }));
		}).catch(function () {}) : Promise.resolve();
		// Never wait longer than 8 seconds.
		var late = new Promise(function (resolve) { setTimeout(resolve, 8000); });
		Promise.race([Promise.all([purge, assets, stores]), late]).then(go, go);
	});
})();
JS;
	}
}
