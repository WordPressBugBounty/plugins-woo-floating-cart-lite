<?php
/**
 * XT Framework 3 parts of Floating Cart: the settings app's live preview, its icon font, Insights.
 *
 * Loaded only when the running framework copy is 3.0.0.22 or newer. Everything else (storefront,
 * Customizer, saved settings) is the 2.x code path, unchanged: the schema reads and writes the
 * same `xt_woofc` option (storage-compatible mode).
 *
 * @package XT_Woo_Floating_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Framework 3 glue.
 */
class XT_Woo_Floating_Cart_V3 {

	const SLUG = 'xt-woo-floating-cart';

	/**
	 * Core.
	 *
	 * @var XT_Woo_Floating_Cart
	 */
	protected $core;

	/**
	 * Constructor.
	 *
	 * @param XT_Woo_Floating_Cart $core Core.
	 */
	public function __construct( $core ) {

		$this->core = $core;

		// Old settings screens (owner, 2026-11-20): the Customizer panel is no longer shown; its links and
		// the plugin row lead to the settings app. Xirki still registers the fields, so the storefront CSS
		// is unchanged, and the stored option stays the one source (nothing migrated or deleted).
		add_action( 'customize_register', array( $this, 'customizer_moved' ), 100000 );
		add_action( 'load-customize.php', array( $this, 'redirect_customizer_links' ) );
		add_filter( $core->plugin_prefix( 'admin_tabs' ), array( $this, 'admin_tabs' ), 999 );

		// Colours picked from the theme palette in the settings app reach the 2.x CSS as theme variables.
		\XTFW\Settings\Legacy_Reads::resolve_presets( 'xt_woofc' );

		// Settings app: the icon font the icon settings are drawn with.
		add_action( 'xtfw_admin_enqueue_' . self::SLUG, array( $this, 'admin_assets' ) );

		// Live preview: the cart can be opened from the preview, and its AJAX refreshes see the draft.
		add_action( 'wp_enqueue_scripts', array( $this, 'preview_assets' ), 30 );
		add_filter( 'xt_woofc_script_vars', array( $this, 'preview_ajax_url' ) );
		// "Hide cart on these pages" in the preview: the cart stays on the page, hidden, so it can come back in place.
		add_filter( 'xt_woofc_keep_hidden_cart', array( $this, 'preview_keep_hidden_cart' ) );
		add_filter( 'xt_woofc_container_class', array( $this, 'preview_hidden_class' ) );
		add_filter( 'xt_woofc_container_attributes', array( $this, 'preview_container_attributes' ) );

		// Insights (only the cart's own AJAX requests count).
		add_action( 'woocommerce_after_cart_item_quantity_update', array( $this, 'record_quantity' ), 10, 4 );
		add_action( 'woocommerce_remove_cart_item', array( $this, 'record_remove' ), 5, 2 );
	}

	/**
	 * Is a module on (true while the framework has no module registry, e.g. on an older copy).
	 *
	 * @param string $id Module id.
	 * @return bool
	 */
	public function module_on( $id ) {
		$modules = $this->core->modules_v3();
		return ! $modules || $modules->is_on( $id );
	}

	/**
	 * Settings app assets.
	 */
	public function admin_assets() {
		// The framework's icon font stylesheet (it holds the cart, close, trash and arrow icon sets).
		if ( ! wp_style_is( 'xt-icons', 'registered' ) && defined( 'XTFW_DIR_CUSTOMIZER' ) ) {
			wp_register_style( 'xt-icons', xtfw_dir_url( XTFW_DIR_CUSTOMIZER ) . '/controls/xt_icons/css/xt-icons.css', array(), XTFW_VERSION );
		}
		wp_enqueue_style( 'xt-icons' );
	}

	/**
	 * Preview frame: `xtWoofcPreview.open` for the schema's "Cart open" state, `refresh` for the parts the
	 * cart re-renders itself, and a re-read of its settings after a part swapped in place.
	 */
	public function preview_assets() {

		if ( ! \XTFW\Preview\Preview::is_active( self::SLUG ) ) {
			return;
		}

		// "Lock page scroll" can be turned on in the preview without a reload: its small script is always there.
		if ( wp_script_is( self::SLUG, 'enqueued' ) && ! wp_script_is( 'xt-body-scroll-lock', 'enqueued' ) ) {
			wp_enqueue_script( 'xt-body-scroll-lock', $this->core->plugin_url( 'public' ) . 'assets/vendors/bodyScrollLock' . XTFW_SCRIPT_SUFFIX . '.js', array(), $this->core->plugin_version(), true );
		}


		wp_register_style( 'xt-woofc-preview', false, array(), $this->core->plugin_version() );
		wp_enqueue_style( 'xt-woofc-preview' );
		wp_add_inline_style(
			'xt-woofc-preview',
			// A page in "Hide cart on these pages" keeps the cart hidden, except in the "Cart open" state
			// (the runtime sets `data-xtfw-state` on <html>): asking to see the open cart shows it on any page.
			'html:not([data-xtfw-state="open"]) #xt_woofc.xt_woofc-preview-hidden{display:none!important}'
		);

		wp_register_script( 'xt-woofc-preview', false, array(), $this->core->plugin_version(), true );
		wp_enqueue_script( 'xt-woofc-preview' );
		wp_add_inline_script(
			'xt-woofc-preview',
			'window.xtWoofcPreview={open:function(){var t=0,go=function(){if(typeof window.xt_woofc_open_cart==="function"&&document.querySelector("#xt_woofc")){window.xt_woofc_open_cart();return;}if(++t<40){setTimeout(go,150);}};go();},'
			// Structural cart settings: the cart's own fragment refresh (with the draft), the cart stays open.
			. 'refresh:function(){return new Promise(function(done){if(typeof window.xt_woofc_refresh_cart!=="function"){throw new Error("no cart");}window.xt_woofc_refresh_cart(function(){done();});});},'
			// Animation type: close the open cart, then open it again with the new motion.
			. 'replay:function(){return new Promise(function(done){if(typeof window.xt_woofc_close_cart==="function"){window.xt_woofc_close_cart();}setTimeout(function(){window.xtWoofcPreview.open();setTimeout(done,50);},800);});}};'
			// A part swapped in place (root classes, script settings, header, trigger…): the cart drops its
			// cached elements and reads its settings again (the 2.x Customizer's own hook for that).
			. 'document.addEventListener("xtfw:part-refreshed",function(){if(window.jQuery){window.jQuery(document.body).trigger("xtfw_customizer_xt_woofc_changed",["",null]);}});'
			// Then, once all the parts of one refresh are in (before the frame reports `xtfw:refreshed`), the
			// cart sets up again what it binds or reads at page load: trigger selectors and hover-to-open,
			// and what the add-ons bind (`xt_woofc_reinit`).
			. '(function(){var q=[];document.addEventListener("xtfw:part-refreshed",function(e){var p=e.detail&&e.detail.part;if(q.indexOf(p)<0){q.push(p);}if(q.length===1){Promise.resolve().then(function(){var parts=q;q=[];if(typeof window.xt_woofc_reinit==="function"){parts.forEach(function(id){window.xt_woofc_reinit(id);});}});}});})();'
			// States that show the open cart in a moment the shopper only sees briefly or after an action: `keep`
			// opens the cart, then puts the moment in place and again after each refresh while the state is on.
			. '(function(){var P=window.xtWoofcPreview,H=document.documentElement,is=function(id){return H.getAttribute("data-xtfw-state")===id;};'
			. 'P.keep=function(id,fn){var run=function(){if(is(id)){fn();}},t=0,go=function(){if(typeof window.xt_woofc_is_cart_open==="function"&&window.xt_woofc_is_cart_open()){setTimeout(run,450);return;}if(++t<60){setTimeout(go,150);}};["xtfw:refreshed","xtfw:part-refreshed"].forEach(function(e){document.addEventListener(e,function(){setTimeout(run,450);});});P.open();go();};'
			// "Cart loading": the loading classes stay on the page (the cart's own requests take them off when done).
			. 'P.loading=function(){var on=function(){if(!is("loading")){return;}var c=H.classList;if(!c.contains("xt_woofc-loading")||c.contains("xt_woofc-stoploading")){c.remove("xt_woofc-stoploading");c.add("xt_woofc-loading");}};new MutationObserver(on).observe(H,{attributes:true,attributeFilter:["class","data-xtfw-state"]});P.keep("loading",on);};'
			// "Cart messages": WooCommerce notices as this store prints them (#xt-woofc-preview-notices) in the cart,
			// and an error in the cart header that stays (no timeout).
			. 'P.notices=function(){P.keep("notices",function(){var t=document.getElementById("xt-woofc-preview-notices"),w=document.querySelector("#xt_woofc .xt_woofc-wc-notices"),F=window.XT_WOOFC_Frontend;if(!t){return;}if(w&&w.textContent.indexOf(t.getAttribute("data-mark"))<0){w.innerHTML=t.innerHTML;}var n=document.querySelector("#xt_woofc .xt_woofc-notice");if(F&&F.cart&&n&&!n.classList.contains("xt_woofc-visible")){F.cart.setNotice(t.getAttribute("data-error"),"error");setTimeout(function(){clearTimeout(F.cart.el.noticeTimeoutId);},300);}});};'
			. '})();'
		);

		add_action( 'wp_footer', array( $this, 'preview_notices_template' ) );
	}

	/**
	 * Preview state "Cart messages": a success, an info and an error notice as WooCommerce prints them on this
	 * store (classic or block notices), copied into the cart by `xtWoofcPreview.notices`.
	 */
	public function preview_notices_template() {

		if ( ! function_exists( 'wc_print_notice' ) ) {
			return;
		}

		$success = __( 'Preview: this is how a success message looks in the cart.', 'woo-floating-cart' );
		$notices = wc_print_notice( $success, 'success', array(), true )
			. wc_print_notice( __( 'Preview: this is how an info message looks in the cart.', 'woo-floating-cart' ), 'notice', array(), true )
			. wc_print_notice( __( 'Preview: this is how an error message looks in the cart.', 'woo-floating-cart' ), 'error', array(), true );

		printf(
			'<template id="xt-woofc-preview-notices" data-mark="%1$s" data-error="%2$s">%3$s</template>',
			esc_attr( $success ),
			esc_attr__( 'Preview: an error in the cart header', 'woo-floating-cart' ),
			$notices // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's notice templates (their icons are SVG), with the plugin's own messages.
		);
	}

	/**
	 * Settings preview: the draft value of the settings the preview sets in place on the cart (`attr` fields
	 * of the `root` part), so the first paint is right; the settings app keeps them in sync.
	 *
	 * @param array $attributes Container attributes.
	 * @return array
	 */
	public function preview_container_attributes( $attributes ) {
		if ( \XTFW\Preview\Preview::is_active( self::SLUG ) ) {
			// "Theme Cart Opens Floating Cart": read on each click of the theme's cart (frontend.js).
			$attributes['data-xtfw-theme-cart-opens-cart'] = $this->core->customizer()->get_option_bool( 'theme_cart_opens_cart', true ) ? '1' : '0';
		}
		return $attributes;
	}

	/**
	 * In the preview, a page listed in "Hide cart on these pages" still renders the cart (hidden).
	 *
	 * @param bool $keep Keep the cart.
	 * @return bool
	 */
	public function preview_keep_hidden_cart( $keep ) {
		return $keep || \XTFW\Preview\Preview::is_active( self::SLUG );
	}

	/**
	 * The hidden cart's class in the preview (the root part takes it in place).
	 *
	 * @param string[] $classes Container classes.
	 * @return string[]
	 */
	public function preview_hidden_class( $classes ) {
		if ( \XTFW\Preview\Preview::is_active( self::SLUG ) && $this->core->frontend()->hidden_on_this_page() ) {
			$classes[] = 'xt_woofc-preview-hidden';
		}
		return $classes;
	}

	/**
	 * In a preview frame the cart's AJAX URL carries the preview token, so refreshed parts show unsaved values.
	 *
	 * @param array $vars Script variables.
	 * @return array
	 */
	public function preview_ajax_url( $vars ) {

		if ( ! \XTFW\Preview\Preview::is_active( self::SLUG ) || empty( $vars['wc_ajax_url'] ) ) {
			return $vars;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified by the framework before is_active() is true.
		$token = isset( $_GET[ \XTFW\Preview\Preview::QUERY_TOKEN ] ) ? sanitize_text_field( wp_unslash( $_GET[ \XTFW\Preview\Preview::QUERY_TOKEN ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Appended by hand: add_query_arg() would encode the `%%endpoint%%` placeholder the script replaces.
		$url                 = (string) $vars['wc_ajax_url'];
		$vars['wc_ajax_url'] = $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . \XTFW\Preview\Preview::QUERY_PLUGIN . '=' . rawurlencode( self::SLUG ) . '&' . \XTFW\Preview\Preview::QUERY_TOKEN . '=' . rawurlencode( $token );

		return $vars;
	}

	/**
	 * Is this one of the cart's own AJAX requests.
	 *
	 * @param string $action wc-ajax action.
	 * @return bool
	 */
	protected function in_cart_request( $action ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing check only.
		return isset( $_GET['wc-ajax'] ) && $action === $_GET['wc-ajax'];
	}

	/**
	 * Record an event when Insights is on.
	 *
	 * @param string $event Event id.
	 * @param array  $data  Event data.
	 */
	protected function record( $event, array $data = array() ) {

		if ( ! $this->module_on( 'insights' ) || ! class_exists( '\XTFW\Events\Recorder' ) ) {
			return;
		}

		\XTFW\Events\Recorder::record( self::SLUG, $event, $data );
	}

	/**
	 * Insights: a quantity changed in the cart.
	 *
	 * @param string  $key          Cart item key.
	 * @param int     $quantity     New quantity.
	 * @param int     $old_quantity Old quantity.
	 * @param WC_Cart $cart         Cart.
	 */
	public function record_quantity( $key, $quantity = 0, $old_quantity = 0, $cart = null ) {

		if ( ! $this->in_cart_request( 'xt_woofc_update' ) || ! $cart || empty( $cart->cart_contents[ $key ]['product_id'] ) ) {
			return;
		}

		$this->record(
			'quantity',
			array(
				'object_id' => (int) $cart->cart_contents[ $key ]['product_id'],
				'value'     => (int) $quantity - (int) $old_quantity,
			)
		);
	}

	/**
	 * Insights: a product removed from the cart.
	 *
	 * @param string  $key  Cart item key.
	 * @param WC_Cart $cart Cart.
	 */
	public function record_remove( $key, $cart = null ) {

		if ( ! $this->in_cart_request( 'xt_woofc_remove' ) || ! $cart || empty( $cart->cart_contents[ $key ]['product_id'] ) ) {
			return;
		}

		$this->record( 'remove', array( 'object_id' => (int) $cart->cart_contents[ $key ]['product_id'] ) );
	}

	/**
	 * Customizer config ids whose panels, sections and controls belong to this plugin.
	 *
	 * @return string[]
	 */
	protected function customizer_ids() {
		return array_filter( array( $this->core->customizer() ? $this->core->customizer()->config_id() : '' ) );
	}

	/**
	 * Does a Customizer panel, section or control id belong to this plugin.
	 *
	 * @param string $id Id.
	 * @return string The 2.x section key ('' for the panel itself), or null when not ours.
	 */
	protected function own_customizer_id( $id ) {
		foreach ( $this->customizer_ids() as $config ) {
			if ( $id === $config ) {
				return '';
			}
			if ( 0 === strpos( (string) $id, $config . '-' ) ) {
				return (string) substr( $id, strlen( $config ) + 1 );
			}
		}
		return null;
	}

	/**
	 * Settings app URL, optionally at a section.
	 *
	 * @param string $section Section id.
	 * @return string
	 */
	public function settings_url( $section = '' ) {
		$url = admin_url( 'admin.php?page=' . rawurlencode( $this->core->v3()->plugin()->menu_slug() ) );
		return '' !== $section ? $url . '#/settings/' . rawurlencode( $section ) : $url;
	}

	/**
	 * Customizer: drop the plugin's panel, sections and controls; one section says where the settings went.
	 *
	 * @param WP_Customize_Manager $wp_customize Customizer.
	 */
	public function customizer_moved( $wp_customize ) {

		foreach ( $wp_customize->controls() as $control ) {
			if ( null !== $this->own_customizer_id( $control->section ) ) {
				$wp_customize->remove_control( $control->id );
			}
		}
		foreach ( $wp_customize->sections() as $section ) {
			if ( null !== $this->own_customizer_id( $section->id ) || null !== $this->own_customizer_id( (string) $section->panel ) ) {
				$wp_customize->remove_section( $section->id );
			}
		}
		foreach ( $wp_customize->panels() as $panel ) {
			if ( null !== $this->own_customizer_id( $panel->id ) ) {
				$wp_customize->remove_panel( $panel->id );
			}
		}

		$id   = self::SLUG . '-moved';
		$name = $this->core->plugin_menu_name();
		$url  = $this->settings_url();

		$wp_customize->add_section(
			$id,
			array(
				'title'    => 'XT ' . $name,
				'priority' => 200,
			)
		);

		$wp_customize->add_control(
			new class( $wp_customize, $id, array( 'section' => $id, 'settings' => array() ), $name, $url ) extends WP_Customize_Control {
				public $type = 'xt-settings-moved';
				protected $xt_name;
				protected $xt_url;
				public function __construct( $manager, $id, $args, $name = '', $url = '' ) {
					parent::__construct( $manager, $id, $args );
					$this->xt_name = $name;
					$this->xt_url  = $url;
				}
				protected function render_content() {
					/* translators: %s: plugin name, e.g. Floating Cart */
					echo '<p>' . esc_html( sprintf( __( 'Settings have moved to XT → %s.', 'woo-floating-cart' ), $this->xt_name ) ) . '</p>';
					echo '<p><a class="button button-primary" target="_top" href="' . esc_url( $this->xt_url ) . '">' . esc_html__( 'Open the settings', 'woo-floating-cart' ) . '</a></p>';
				}
			}
		);
	}

	/**
	 * Links to the old Customizer panel or sections (bookmarks, XT dashboard, docs) open the settings app.
	 */
	public function redirect_customizer_links() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$focus = isset( $_GET['autofocus'] ) && is_array( $_GET['autofocus'] ) ? map_deep( wp_unslash( $_GET['autofocus'] ), 'sanitize_text_field' ) : array();

		foreach ( array( 'section', 'panel', 'control' ) as $type ) {
			if ( empty( $focus[ $type ] ) || ! is_string( $focus[ $type ] ) ) {
				continue;
			}
			$key = $this->own_customizer_id( $focus[ $type ] );
			if ( null !== $key ) {
				wp_safe_redirect( $this->settings_url( 'section' === $type ? $key : '' ) );
				exit;
			}
		}
	}

	/**
	 * Plugin tabs: the "Customize" tab and plugin row link become "Settings", opening the settings app.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function admin_tabs( $tabs ) {

		foreach ( $tabs as $i => $tab ) {
			if ( isset( $tab['id'] ) && 'customizer' === $tab['id'] ) {
				$tabs[ $i ]['title']       = __( 'Settings', 'woo-floating-cart' );
				$tabs[ $i ]['redirect']    = $this->settings_url();
				$tabs[ $i ]['action_link'] = array(
					'url'   => $this->settings_url(),
					'title' => __( 'Settings', 'woo-floating-cart' ),
				);
			}
		}

		return $tabs;
	}
}
