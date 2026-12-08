<?php
/**
 * "Pro is on its way": the pricing and trial screens of a plugin whose Pro plan is not on sale yet.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Admin;

use XTFW\Core\Framework;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The licensing service's pricing app expects at least one paid plan; a product that only has its
 * Free plan published (new plugins before their Pro plans are created) left a blank page and a
 * script error. When the product has no paid plan on sale, the pricing screen shows this instead:
 * what Pro will add (from the plugin's schema), the way back to its settings, and the XT bundle
 * when one is configured. Once a paid plan is published, the normal pricing screen is back within
 * six hours (the check is cached; the `xtfw_has_paid_plans` filter overrides it).
 */
class Pro_Soon {

	/** Cache key prefix (site transient, per product id). */
	const CACHE = 'xtfw_paid_plans_';

	/**
	 * Wire one plugin's licensing instance.
	 *
	 * @param \XTFW_Framework $core Plugin core.
	 * @param object          $fs   Licensing SDK instance of the plugin.
	 * @return void
	 */
	public static function attach( $core, $fs ) {

		if ( ! is_object( $fs ) || ! method_exists( $fs, 'add_filter' ) ) {
			return;
		}

		$fs->add_filter(
			'templates/pricing.php',
			function ( $html ) use ( $core, $fs ) {
				if ( self::has_paid_plans( $fs ) ) {
					return $html;
				}
				// The template already queued the pricing app; without its container it would throw.
				wp_dequeue_script( 'freemius-pricing' );
				return self::render( $core, $fs );
			}
		);

		// No trial promotion ("Start free trial", the menu counter) for a Pro that is not on sale.
		$fs->add_filter(
			'show_trial',
			function ( $show ) use ( $fs ) {
				return $show && self::has_paid_plans( $fs );
			}
		);

		add_action(
			'admin_init',
			function () use ( $fs ) {
				if ( wp_doing_ajax() || ! method_exists( $fs, 'is_in_trial_promotion' ) || ! method_exists( $fs, 'remove_sticky' ) ) {
					return;
				}
				if ( $fs->is_in_trial_promotion() && ! self::has_paid_plans( $fs ) ) {
					$fs->remove_sticky( 'trial_promotion' );
				}
			},
			5 // Before the SDK counts the promotion on its menu item (10).
		);

		add_action(
			'admin_enqueue_scripts',
			function () use ( $core, $fs ) {
				if ( self::is_pricing_screen( $fs ) && ! self::has_paid_plans( $fs ) ) {
					wp_enqueue_style( 'xtfw-pro-soon', xtfw_dir_url( XTFW_DIR . '/assets/css' ) . '/pro-soon.css', array(), XTFW_VERSION );
					wp_add_inline_style( 'xtfw-pro-soon', self::font_face() );
				}
			}
		);
	}

	/**
	 * Is this request the plugin's pricing (or trial) screen?
	 *
	 * @param object $fs Licensing SDK instance.
	 * @return bool
	 */
	public static function is_pricing_screen( $fs ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing.
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		return '' !== $page && method_exists( $fs, 'get_menu_slug' ) && $page === $fs->get_menu_slug() . '-pricing';
	}

	/**
	 * Does the product have a paid plan on sale? On the pricing screen, asks the licensing API the
	 * same question the pricing app asks, every six hours (every day once it has one). Unknown (API down, licence holder)
	 * counts as yes, so the normal pricing screen is never hidden by mistake.
	 *
	 * @param object $fs Licensing SDK instance.
	 * @return bool
	 */
	public static function has_paid_plans( $fs ) {

		if ( ! is_object( $fs ) || ! method_exists( $fs, 'get_api_plugin_scope' ) || ! method_exists( $fs, 'get_id' ) ) {
			return true;
		}

		/**
		 * Filters whether the product has a paid plan on sale (null: ask the licensing API).
		 *
		 * @param bool|null $has Has paid plans.
		 * @param object    $fs  Licensing SDK instance.
		 */
		$forced = apply_filters( 'xtfw_has_paid_plans', null, $fs );
		if ( null !== $forced ) {
			return (bool) $forced;
		}

		if ( method_exists( $fs, 'has_active_valid_license' ) && $fs->has_active_valid_license() ) {
			return true;
		}

		$key    = self::CACHE . $fs->get_id();
		$cached = get_site_transient( $key );

		if ( 'yes' === $cached || 'no' === $cached ) {
			return 'yes' === $cached;
		}

		// The licensing API is asked only on the pricing screen the site owner opened, never on
		// other admin pages (WordPress.org guideline 7: no request without the owner's action).
		if ( ! self::is_pricing_screen( $fs ) ) {
			return true;
		}

		try {
			$path   = 'pricing.json?is_enriched=true';
			$path   = method_exists( $fs, 'add_show_pending' ) ? $fs->add_show_pending( $path ) : $path;
			$result = $fs->get_api_plugin_scope()->get( $path );
		} catch ( \Throwable $e ) {
			return true;
		}

		if ( ! is_object( $result ) || isset( $result->error ) || ! isset( $result->plans ) || ! is_array( $result->plans ) ) {
			return true;
		}

		$paid = self::plans_have_pricing( $result->plans );

		set_site_transient( $key, $paid ? 'yes' : 'no', $paid ? DAY_IN_SECONDS : 6 * HOUR_IN_SECONDS );

		return $paid;
	}

	/**
	 * Does any of these plans have prices (a paid plan)?
	 *
	 * @param array $plans Plans from the pricing API.
	 * @return bool True when a plan has prices.
	 */
	public static function plans_have_pricing( array $plans ) {

		foreach ( $plans as $plan ) {
			if ( is_object( $plan ) && ! empty( $plan->pricing ) ) {
				return true;
			}
			if ( is_array( $plan ) && ! empty( $plan['pricing'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What Pro will add, from the plugin's schema: its Pro modules (title, description), else its
	 * Pro sections.
	 *
	 * @param string $slug Plugin slug.
	 * @return array[] `title`, `description`.
	 */
	public static function pro_items( $slug ) {

		$services = class_exists( '\XTFW\Core\Framework' ) ? Framework::services( $slug ) : null;

		if ( ! $services ) {
			return array();
		}

		try {
			$schema = $services->schema();
		} catch ( \Throwable $e ) {
			return array();
		}

		$items = array();

		foreach ( (array) $schema->modules() as $module ) {
			if ( isset( $module['tier'] ) && 'pro' === $module['tier'] ) {
				$items[] = array(
					'title'       => (string) $module['title'],
					'description' => isset( $module['description'] ) ? (string) $module['description'] : '',
				);
			}
		}

		if ( ! $items ) {
			foreach ( (array) $schema->sections() as $section ) {
				if ( isset( $section['tier'] ) && 'pro' === $section['tier'] ) {
					$items[] = array(
						'title'       => (string) $section['title'],
						'description' => isset( $section['description'] ) ? (string) $section['description'] : '',
					);
				}
			}
		}

		/**
		 * Filters the list on the "Pro is on its way" screen.
		 *
		 * @param array[] $items `title`, `description`.
		 * @param string  $slug  Plugin slug.
		 */
		return (array) apply_filters( 'xtfw_pro_soon_items', $items, $slug );
	}

	/**
	 * The screen.
	 *
	 * @param \XTFW_Framework $core Plugin core.
	 * @param object          $fs   Licensing SDK instance.
	 * @return string HTML.
	 */
	public static function render( $core, $fs ) {

		$slug     = $core->plugin_slug();
		$name     = $core->plugin_menu_name();
		$icon     = method_exists( $core, 'plugin_icon_url' ) ? $core->plugin_icon_url() : '';
		$is_v3    = method_exists( $core, 'v3' ) && $core->v3();
		$admin    = (string) $core->plugin_admin_url();
		$settings = $is_v3 && false === strpos( $admin, '#' ) ? $admin . '#/settings' : $admin;
		$compare  = $is_v3 && false === strpos( $admin, '#' ) ? $admin . '#/compare' : '';
		$items    = self::pro_items( $slug );

		$bundle = '';
		if ( method_exists( $fs, 'get_bundle_id' ) && null !== $fs->get_bundle_id() && function_exists( 'xtfw_bundle_url' ) ) {
			$bundle = xtfw_bundle_url( $slug . '/pro-soon' );
		}
		/**
		 * Filters the XT bundle link on the "Pro is on its way" screen ('' hides it).
		 *
		 * @param string $bundle URL.
		 * @param string $slug   Plugin slug.
		 */
		$bundle = (string) apply_filters( 'xtfw_pro_soon_bundle_url', $bundle, $slug );

		ob_start();
		?>
		<div class="wrap xtfw-prosoon">
			<h1 class="screen-reader-text">
				<?php
				/* translators: %s: plugin name. */
				echo esc_html( sprintf( __( '%s Pro', 'xt-framework' ), $name ) );
				?>
			</h1>
			<section class="xps-card" aria-labelledby="xps-title">
				<div class="xps-head">
					<?php if ( '' !== $icon ) : ?>
						<span class="xps-icon" aria-hidden="true">
							<img src="<?php echo esc_url( $icon ); ?>" alt="" width="56" height="56">
							<span class="xps-badge"><?php esc_html_e( 'Pro', 'xt-framework' ); ?></span>
						</span>
					<?php endif; ?>
					<div>
						<h2 id="xps-title"><?php esc_html_e( 'Pro is on its way', 'xt-framework' ); ?></h2>
						<p class="xps-lede">
							<?php
							/* translators: %s: plugin name. */
							echo esc_html( sprintf( __( '%s Pro is not available to purchase yet. Everything in the free version works today, and this page will show the plans as soon as Pro launches.', 'xt-framework' ), $name ) );
							?>
						</p>
					</div>
				</div>

				<?php if ( $items ) : ?>
					<h3 class="xps-sub"><?php esc_html_e( 'What Pro will add', 'xt-framework' ); ?></h3>
					<ul class="xps-list">
						<?php foreach ( $items as $item ) : ?>
							<li>
								<svg class="xps-mark" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M8 3.5v9M3.5 8h9" /></svg>
								<span>
									<b><?php echo esc_html( $item['title'] ); ?></b>
									<?php if ( '' !== trim( (string) $item['description'] ) ) : ?>
										<span><?php echo esc_html( $item['description'] ); ?></span>
									<?php endif; ?>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<div class="xps-acts">
					<a class="xps-btn is-primary" href="<?php echo esc_url( $settings ); ?>">
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( 'Back to %s', 'xt-framework' ), $name ) );
						?>
					</a>
					<?php if ( '' !== $compare ) : ?>
						<a class="xps-btn" href="<?php echo esc_url( $compare ); ?>"><?php esc_html_e( 'Compare Free and Pro', 'xt-framework' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $bundle ) : ?>
						<a class="xps-btn" href="<?php echo esc_url( $bundle ); ?>" target="_blank" rel="noopener">
							<?php esc_html_e( 'See the XT bundle', 'xt-framework' ); ?>
							<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'xt-framework' ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			</section>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Mona Sans from the framework's own fonts folder.
	 *
	 * @return string CSS.
	 */
	private static function font_face() {

		$fonts = glob( XTFW_DIR . '/build/fonts/mona-sans-*.woff2' );

		if ( empty( $fonts ) ) {
			return '';
		}

		$url = xtfw_dir_url( XTFW_DIR . '/build/fonts' ) . '/' . basename( $fonts[0] );

		return '@font-face{font-display:swap;font-family:"Mona Sans";font-stretch:75% 125%;font-weight:200 900;src:url("' . esc_url_raw( $url ) . '") format("woff2")}';
	}
}
