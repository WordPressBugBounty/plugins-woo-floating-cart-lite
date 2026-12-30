<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'XTFW_Notices' ) ) {

	/**
	 * WordPress Backend & Frontend Message Handler Class
	 * Class that takes care of rendering admin notices
	 *
	 *
	 * This class provides a reusable wordpress admin messaging facility for setting
	 * and displaying messages and error messages across admin page requests or frontend pages without
	 * resorting to passing the messages as query vars
	 *
	 * @since      1.0.0
	 * @package    XTFW_Framework
	 * @subpackage XTFW_Framework/includes
	 * @author     XplodedThemes
	 *
	 * @version 1.0.0
	 */
	class XTFW_Notices {

		/** transient message prefix */
		const MESSAGE_TRANSIENT_PREFIX = '_xtfw_notice_';

		/** the message id GET name */
		const MESSAGE_ID_GET_NAME = 'xtfw_notice';

		/** user meta holding the notices a user dismissed (id => time); delete it to see them again */
		const DISMISSED_META = 'xtfw_dismissed_notices';

		/** @var string unique message identifier, defaults to __FILE__ unless otherwise set */
		private $message_id;

		/** @var string title to be shown before the notice */
		private $title;

		/** @var array array of messages */
		private $messages = array();

        /** @var array array of message classes */
        private $classes = array();

		/** @var array unique ids of messages that are queued again on every request, so a redirect doesn't carry them */
		private $no_carry = array();

		/** @var array unique ids of messages that came with a redirect: the result of what was just done */
		private $results = array();

		/** @var bool $frontend */
		private $frontend;

        private static $backend_rendered = array();
        private static $frontend_rendered = array();

		/** @var bool $woocommerce_notices */
		private $woocommerce_notices;

		/** @var XTFW_Framework|null plugin the notices belong to (name, icon, modules) */
		private $core;

		/** @var array notice context without a plugin: `icon` URL */
		private $context = array();

		/** @var bool admin-post handler and the "deactivated" notice are hooked once per request */
		private static $actions_hooked = false;

		/** @var bool icon map for other notices (Freemius) printed once per page */
		private static $icons_printed = false;

		private $woocommerce_notice_types_map = array(
			'error'   => 'error',
			'warning' => 'error',
			'success' => 'message',
			'info'    => 'info',
		);

		/**
		 * Construct and initialize the admin message handler class
		 *
		 * @param string $message_id optional message id.  Best practice is to set
		 *        this to a unique identifier based on the client plugin, such as __FILE__
		 *
		 * @since 1.0
		 */
		public function __construct( $message_id, $title = null, $frontend = false, $woocommerce_notices = false ) {

			$this->message_id          = $message_id . ( $frontend ? '-frontend' : '' );
			$this->title               = $title;
			$this->frontend            = $frontend;
			$this->woocommerce_notices = $woocommerce_notices;

			// load any available messages
			add_action( 'init', array( $this, 'load_messages' ) );
			add_filter( 'wp_redirect', array( $this, 'redirect' ), 1, 2 );

			if ( is_admin() && !$this->frontend) {

				add_action( 'admin_notices', array( $this, 'render_backend_messages' ) );
                add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_backend_assets' ) );

				self::hook_actions();

            } else {

				add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
			}

		}

		/**
		 * The plugin these notices belong to: its icon and name head each notice.
		 *
		 * @param XTFW_Framework $core Plugin core.
		 */
		public function set_core( $core ) {
			$this->core = $core;
		}

		/**
		 * Context for notices without a plugin core (the framework's own notices).
		 *
		 * @param array $context `icon` URL.
		 */
		public function set_context( array $context ) {
			$this->context = $context;
		}

		/**
		 * Persist messages
		 *
		 * @return boolean true if any messages were set, false otherwise
		 * @since 1.0
		 */
		public function set_messages() {

			// Only messages a redirect would lose; ones queued again on every request stay behind.
			$messages = array();

			foreach ( $this->messages as $type => $list ) {
				foreach ( (array) $list as $unique_id => $message ) {
					if ( empty( $this->no_carry[ $unique_id ] ) ) {
						$messages[ $type ][ $unique_id ] = $message;
					}
				}
			}

			// any messages to persist?
			if ( $messages ) {

				set_transient(
					self::MESSAGE_TRANSIENT_PREFIX . $this->get_message_id(),
					array(
						'messages' => $messages
					),
					60 * 60
				);

				return true;
			}

			return false;
		}


		/**
		 * Loads messages
		 *
		 * @since 1.0
		 */
		public function load_messages() {

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only: shows a one-time message after a redirect.
			if ( isset( $_GET[ self::MESSAGE_ID_GET_NAME ] ) && $this->get_message_id() == $_GET[ self::MESSAGE_ID_GET_NAME ] ) {
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
				
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, see above.
				$message_id_get_name = sanitize_key( wp_unslash( $_GET[ self::MESSAGE_ID_GET_NAME ] ) );

				$transient_key = self::MESSAGE_TRANSIENT_PREFIX . $message_id_get_name;
				
				$memo = get_transient( $transient_key );

				if ( isset( $memo['messages'] ) ) {
					$this->messages = $memo['messages'];
					foreach ( (array) $this->messages as $list ) {
						$this->results += array_fill_keys( array_keys( (array) $list ), true );
					}
				}

				$this->clear_messages( $message_id_get_name );
			}
		}


		/**
		 * Clear messages and errors
		 *
		 * @param string $id the messages identifier
		 *
		 * @since 1.0
		 */
		public function clear_messages( $id ) {
			delete_transient( self::MESSAGE_TRANSIENT_PREFIX . $id );
		}


		/**
		 * Add an error message.
		 *
		 * @param string $message message
		 *
		 * @since 1.0
		 */
		public function add_error_message( $message, $classes = array(), $carry = true ) {

			$this->add_message( $message, 'error', $classes, $carry );
		}

		/**
		 * Add an warning message.
		 *
		 * @param string $message message
		 *
		 * @since 1.0
		 */
		public function add_warning_message( $message, $classes = array(), $carry = true ) {

			$this->add_message( $message, 'warning', $classes, $carry );
		}

		/**
		 * Add an success message.
		 *
		 * @param string $message message
		 *
		 * @since 1.0
		 */
		public function add_success_message( $message, $classes = array(), $carry = true ) {

			$this->add_message( $message, 'success', $classes, $carry );
		}

		/**
		 * Add an info message.
		 *
		 * @param string $message message
		 *
		 * @since 1.0
		 */
		public function add_info_message( $message, $classes = array(), $carry = true ) {

			$this->add_message( $message, 'info', $classes, $carry );
		}

		/**
		 * Add a message.
		 *
		 * @param string $message the message to add
		 * @param bool $type message type
		 *
		 * @since 1.0
		 */
		public function add_message( $message, $type = 'info', $classes = array(), $carry = true ) {

			$shared = $this->already_loaded_notice( $message );
			if ( $shared ) {
				$message = $shared;
				$type    = 'info';
				$carry   = false; // Recomputed on every request; a redirect must not carry it.
			}

		    $unique_id = $this->unique_id($type, $message);
			$this->messages[ $type ][$unique_id ] = $message;
			$this->classes[ $unique_id ] = $classes;

			// $carry false: the message is queued again on every request (review, conflicts, status), so it
			// is shown on the page after a redirect anyway and needs no `xtfw_notice` parameter.
			if ( $carry ) {
				unset( $this->no_carry[ $unique_id ] );
			} else {
				$this->no_carry[ $unique_id ] = true;
			}
		}


		/**
		 * Get error count.
		 *
		 * @return int error message count
		 * @since 1.0
		 */
		public function error_message_count() {
			return sizeof( $this->get_error_messages() );
		}

		/**
		 * Get warning count.
		 *
		 * @return int warning count
		 * @since 1.0
		 */
		public function warning_message_count() {
			return sizeof( $this->get_warning_messages() );
		}

		/**
		 * Get info message count.
		 *
		 * @return int success count
		 * @since 1.0
		 */
		public function info_message_count() {
			return sizeof( $this->get_info_messages() );
		}

		/**
		 * Get success count.
		 *
		 * @return int success count
		 * @since 1.0
		 */
		public function success_message_count() {
			return sizeof( $this->get_success_messages() );
		}

		/**
		 * Get message count.
		 *
		 * @return int message count
		 * @since 1.0
		 */
		public function message_count() {
			return $this->error_message_count() + $this->warning_message_count() + $this->info_message_count() + $this->success_message_count();
		}


		/**
		 * Get error messages
		 *
		 * @return array of error message strings
		 * @since 1.0
		 */
		public function get_error_messages() {

			return $this->get_messages( 'error' );
		}

		/**
		 * Get an error message
		 *
		 * @param int $index the error index
		 *
		 * @return string the error message
		 * @since 1.0
		 */
		public function get_error_message( $index ) {

			$messages = $this->get_error_messages();

			return isset( $messages[ $index ] ) ? $messages[ $index ] : '';
		}


		/**
		 * Get warning messages
		 *
		 * @return array of warning message strings
		 * @since 1.0
		 */
		public function get_warning_messages() {

			return $this->get_messages( 'warning' );
		}

		/**
		 * Get an warning message
		 *
		 * @param int $index the warning index
		 *
		 * @return string the warning message
		 * @since 1.0
		 */
		public function get_warning_message( $index ) {

			$messages = $this->get_warning_messages();

			return isset( $messages[ $index ] ) ? $messages[ $index ] : '';
		}


		/**
		 * Get success messages
		 *
		 * @return array of success message strings
		 * @since 1.0
		 */
		public function get_success_messages() {

			return $this->get_messages( 'success' );
		}

		/**
		 * Get an success message
		 *
		 * @param int $index the success index
		 *
		 * @return string the success message
		 * @since 1.0
		 */
		public function get_success_message( $index ) {

			$messages = $this->get_success_messages();

			return isset( $messages[ $index ] ) ? $messages[ $index ] : '';
		}

		/**
		 * Get info messages
		 *
		 * @return array of info message strings
		 * @since 1.0
		 */
		public function get_info_messages() {

			return $this->get_messages( 'info' );
		}

		/**
		 * Get an info message
		 *
		 * @param int $index the info index
		 *
		 * @return string the info message
		 * @since 1.0
		 */
		public function get_info_message( $index ) {

			$messages = $this->get_info_messages();

			return isset( $messages[ $index ] ) ? $messages[ $index ] : '';
		}

		/**
		 * Get messages
		 *
		 * @param string $type type of messages
		 *
		 * @return array of message strings
		 * @since 1.0
		 */
		public function get_messages( $type = null ) {

			if ( empty( $type ) ) {

				// get all messages
				return $this->messages;

			} else {

				// get messages by type
				return ! empty( $this->messages[ $type ] ) ? $this->messages[ $type ] : array();
			}
		}

		/**
		 * Render frontend errors and messages.
		 *
		 * @since 1.0
		 */
		public function show_messages() {

            $this->render_frontend_messages();
		}

		/**
		 * Is this a screen a quiet plugin ('quiet_notices' in its plugin array) keeps free of notices.
		 * A missing requirement still shows: a plugin that can't start has no page to say it on.
		 *
		 * @return bool
		 * @since 3.0.0.49
		 */
		private function is_quiet() {

			if ( ! class_exists( '\\XTFW\\Admin\\Quiet' ) ) {
				return false;
			}

			if ( ! is_object( $this->core ) ) {
				return ! empty( $this->context ) && \XTFW\Admin\Quiet::everyone();
			}

			return $this->core->plugin_dependencies()->passed() && \XTFW\Admin\Quiet::hides( $this->core );
		}

		/**
		 * Render backend errors and messages.
		 *
		 * @since 1.0
		 */
		public function render_backend_messages() {

			if ( $this->is_quiet() ) {
				return;
			}

		    if($this->message_count() > 0 && is_admin() && !is_customize_preview()) {

                foreach ($this->get_messages() as $type => $messages) {

                    foreach ($messages as $message) {

                        $unique_id = $this->unique_id($type, $message);

                        if(empty(self::$backend_rendered[$unique_id] )) {

                            $classes = $this->get_message_classes($unique_id);
                            if ( ! $this->to_stack( $type, $message ) ) {
                                self::print_assets();
                                echo wp_kses_post($this->get_backend_message_output($type, $message, $classes));
                            }

                            self::$backend_rendered[$unique_id] = true;
                        }

                    }

                }
            }
		}

        /**
         * Render the errors and messages within the frontend.
         *
         * @param array $classes
         * @since 1.0
         */
		public function render_frontend_messages($classes = array()) {

            if (!is_admin() && $this->frontend) {

                self::$frontend_rendered = array();

                $classes = implode(" ", array_merge(array("xt-framework-notices"), $classes));

                echo '<div class="'.esc_attr($classes).'">';

                foreach ($this->get_messages() as $type => $messages) {

                    foreach ($messages as $message) {

                        $unique_id = $this->unique_id($type, $message);

                        if(empty(self::$frontend_rendered[$unique_id] )) {
                            $classes = $this->get_message_classes($unique_id);
                            echo wp_kses_post($this->get_frontend_message_output($type, $message, $classes));

                            self::$frontend_rendered[$unique_id] = true;
                        }

                    }
                }

                echo '</div>';
            }
		}


		/**
		 * get the error or message output for the backend.
		 *
		 * Every XT admin notice is a plain WordPress notice: `.notice notice-{type}`, the coloured left
		 * border for the tone, WordPress' own buttons and links, and WordPress' dismiss button. The
		 * plugin's icon (40px, left) is the one personal touch.
		 *
		 * `$message` is a string (`{title}` is the plugin's name), a 2.x `array( left, right )` pair
		 * (text, action buttons) or a structured array:
		 * `text`, `plugins` (array of `name`, `icon`), `actions` (array of `label`, `url`, `primary`,
		 * `link` (a text link, not a button), `target`, `attrs`), `actions_attrs`, `note`, `icon`,
		 * `label`, `id` (stable dismiss id), `dismissible`, `dismiss_label`, `dismiss_attrs`.
		 *
		 * @param string       $type           error|warning|success|info.
		 * @param string|array $message        Message.
		 * @param array        $extraClasses   Extra classes.
		 * @param bool         $is_dismissible Dismissible.
		 * @since 1.0
		 */
		public function get_backend_message_output( $type, $message, $extraClasses = array(), $is_dismissible = false ) {

			$n = $this->normalize_message( $type, $message );

			$id = 'xtfw_hide_notice_' . ( '' !== $n['id'] ? $n['id'] : $this->unique_id( $type, $message ) );

			$dismissible = null !== $n['dismissible'] ? (bool) $n['dismissible'] : ( 'info' === $type || $is_dismissible );

			if ( $dismissible && self::is_dismissed( $id ) ) {
				return '';
			}

			$tone = in_array( $type, array( 'error', 'warning', 'success', 'info' ), true ) ? $type : 'info';

			$classes = array_merge(
				array(
					'notice',
					'notice-' . $tone,
					'xt-framework-notice',
					'xtfw-n',
				),
				(array) $extraClasses
			);

			if ( '' !== $n['icon'] ) {
				$classes[] = 'xtfw-n--icon';
			}

			if ( $dismissible ) {
				$classes[] = 'is-dismissible';
			}

			$out = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-id="' . esc_attr( $id ) . '">';

			if ( '' !== $n['icon'] ) {
				$out .= '<img class="xtfw-n-icon" src="' . esc_url( $n['icon'] ) . '" alt="" width="40" height="40" loading="lazy" decoding="async">';
			}

			$out .= '<div class="xtfw-n-body">';

			// The plugin's name leads the sentence, once.
			$text = $n['text'];
			if ( '' !== $n['label'] && false === strpos( wp_strip_all_tags( $text ), $n['label'] ) ) {
				$text = '<strong>' . esc_html( $n['label'] ) . ':</strong> ' . $text;
			}
			$out .= '<p class="xtfw-n-text">' . $text . '</p>';

			if ( ! empty( $n['plugins'] ) ) {
				$names = array();
				foreach ( $n['plugins'] as $plugin ) {
					$names[] = esc_html( $plugin['name'] );
				}
				$out .= '<p class="xtfw-n-plugins">' . implode( ', ', $names ) . '</p>';
			}

			if ( ! empty( $n['actions'] ) || '' !== $n['actions_html'] ) {
				$out .= '<p class="xtfw-n-acts"' . self::html_attrs( $n['actions_attrs'] ) . '>';
				foreach ( $n['actions'] as $action ) {
					if ( ! empty( $action['link'] ) ) {
						$class = 'xtfw-n-link';
					} else {
						$class = 'button' . ( ! empty( $action['primary'] ) ? ' button-primary' : '' );
					}
					$attrs = array_merge(
						array(
							'class' => $class,
							'href'  => isset( $action['url'] ) ? $action['url'] : '#',
						),
						isset( $action['attrs'] ) ? (array) $action['attrs'] : array()
					);
					if ( ! empty( $action['target'] ) ) {
						$attrs['target'] = $action['target'];
						if ( '_blank' === $action['target'] ) {
							$attrs['rel'] = 'noopener';
						}
					}
					$out .= '<a' . self::html_attrs( $attrs ) . '>' . esc_html( $action['label'] );
					if ( ! empty( $action['target'] ) && '_blank' === $action['target'] ) {
						$out .= '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'xt-framework' ) . '</span>';
					}
					$out .= '</a> ';
				}
				$out .= $n['actions_html'];
				$out .= '</p>';
			}

			if ( '' !== $n['note'] ) {
				$out .= '<p class="xtfw-n-note description">' . $n['note'] . '</p>';
			}

			$out .= '</div>';

			if ( $dismissible ) {
				// WordPress' own dismiss button: core skips notices that already have one.
				$dismiss_attrs = array_merge(
					array(
						'type'  => 'button',
						'class' => 'notice-dismiss',
					),
					$n['dismiss_attrs']
				);
				$out .= '<button' . self::html_attrs( $dismiss_attrs ) . '><span class="screen-reader-text">' . esc_html( '' !== $n['dismiss_label'] ? $n['dismiss_label'] : __( 'Dismiss this notice.', 'xt-framework' ) ) . '</span></button>';
			}

			$out .= '</div>';

			return $out;
		}

		/**
		 * Put a message in the notification stack (Notices\Stack) instead of printing it, while
		 * WordPress prints the screen's notices.
		 *
		 * @since 3.0.0.50
		 * @param string       $type    error|warning|success|info.
		 * @param string|array $message Message, in any of the shapes get_backend_message_output() takes.
		 * @return bool Taken.
		 */
		public function to_stack( $type, $message ) {

			if ( ! class_exists( '\\XTFW\\Notices\\Stack' ) || ! \XTFW\Notices\Stack::collecting() ) {
				return false;
			}

			$n         = $this->normalize_message( $type, $message );
			$unique_id = $this->unique_id( $type, $message );
			$id        = 'xtfw_hide_notice_' . ( '' !== $n['id'] ? $n['id'] : $unique_id );
			$review    = 0 === strpos( $n['id'], 'review-' );

			// What was just done says so once; hiding "could not be saved" must not hide the next one.
			$posted = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
			$once   = 'success' === $type || ! empty( $this->results[ $unique_id ] ) || ( $posted && empty( $this->no_carry[ $unique_id ] ) );

			$problem = ! $once && in_array( $type, array( 'error', 'warning' ), true );

			if ( ! $once && ! $problem && self::is_dismissed( $id ) ) {
				return true;
			}

			$split = \XTFW\Notices\Markup::split( $n['text'] );
			$notes = array_filter( array( wp_kses_post( implode( ', ', wp_list_pluck( $n['plugins'], 'name' ) ) ), wp_kses_post( $n['note'] ) ) );

			\XTFW\Notices\Stack::add(
				array(
					'src'     => $review ? 'review' : 'framework',
					'plugin'  => $this->core ? (string) $this->core->plugin_slug() : '',
					'id'      => $review ? 'review' : sanitize_key( $id ),
					'name'    => $review ? (string) $this->core->plugin_menu_name() : $n['label'],
					'icon'    => $n['icon'],
					'tone'    => $type,
					'text'    => $split['text'],
					'rank'    => $review ? \XTFW\Notices\Stack::NEWS : ( $once ? ( 'success' === $type ? \XTFW\Notices\Stack::RESULT : \XTFW\Notices\Stack::PROBLEM ) : \XTFW\Notices\Stack::INFO ),
					'problem' => $problem,
					'once'    => $once,
					'promo'   => $review,
					'actions' => array_merge( array_values( $n['actions'] ), $split['actions'], \XTFW\Notices\Markup::split( $n['actions_html'] )['actions'] ),
					'row'     => $n['actions_attrs'],
					'note'    => implode( '<br>', $notes ),
				)
			);

			return true;
		}

		/**
		 * Dismissed notices, per user: `xtfw_dismissed_notices` user meta (notice id => time).
		 * To show them again (testing): `wp user meta delete <user> xtfw_dismissed_notices`.
		 * The `xtfw_hide_notice_*` cookie of earlier versions still counts.
		 *
		 * @param string $id Notice id (`xtfw_hide_notice_…`).
		 * @return bool
		 */
		public static function is_dismissed( $id ) {

			if ( ! empty( $_COOKIE[ $id ] ) && 'yes' === $_COOKIE[ $id ] ) {
				return true;
			}

			$user = get_current_user_id();
			if ( ! $user ) {
				return false;
			}

			$dismissed = get_user_meta( $user, self::DISMISSED_META, true );

			return is_array( $dismissed ) && isset( $dismissed[ $id ] );
		}

		/**
		 * Ajax: remember a dismissed notice for the current user.
		 */
		public static function ajax_dismiss() {

			check_ajax_referer( 'xtfw_notices', '_nonce' );

			$id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';

			if ( 0 !== strpos( $id, 'xtfw_hide_notice_' ) || ! current_user_can( 'read' ) ) {
				wp_send_json_error( null, 400 );
			}

			// One list with the XT dashboard's notices and the notification stack.
			\XTFW\Notices\Stack::remember( array( $id ) );

			wp_send_json_success();
		}

		/**
		 * Ajax: deactivate a plugin from its notice (the "already built in" notice), without a reload.
		 * The link's admin-post URL stays as the no-JavaScript fallback.
		 */
		public static function ajax_deactivate() {

			$basename = isset( $_POST['plugin'] ) && is_scalar( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : '';

			check_ajax_referer( 'xtfw_deactivate_' . $basename, '_nonce' );

			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$plugins = get_plugins();

			if ( '' === $basename || ! isset( $plugins[ $basename ] ) || ! current_user_can( 'deactivate_plugin', $basename ) || ( is_multisite() && is_plugin_active_for_network( $basename ) ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'You are not allowed to deactivate this plugin.', 'xt-framework' ) ), 403 );
			}

			deactivate_plugins( $basename );

			if ( is_plugin_active( $basename ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'The plugin could not be deactivated. Try again from the Plugins screen.', 'xt-framework' ) ), 500 );
			}

			// Names as the notice showed them (menu names); only text, escaped when printed.
			$name = isset( $_POST['name'] ) && is_scalar( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
			$by   = isset( $_POST['by'] ) && is_scalar( $_POST['by'] ) ? sanitize_text_field( wp_unslash( $_POST['by'] ) ) : '';

			wp_send_json_success( array( 'message' => self::deactivated_text( '' !== $name ? $name : $plugins[ $basename ]['Name'], $by ) ) );
		}

		/**
		 * "X is deactivated. Its features keep working through Y." (escaped HTML).
		 *
		 * @param string $name Deactivated plugin's name.
		 * @param string $by   Names of the plugins that include it, or ''.
		 * @return string
		 */
		public static function deactivated_text( $name, $by = '' ) {

			if ( '' !== $by ) {
				return sprintf(
					/* translators: 1: plugin name, 2: names of the plugins that include it. */
					esc_html__( '%1$s is deactivated. Its features keep working through %2$s.', 'xt-framework' ),
					'<strong>' . esc_html( $name ) . '</strong>',
					'<strong>' . esc_html( $by ) . '</strong>'
				);
			}

			return sprintf(
				/* translators: %s: plugin name. */
				esc_html__( '%s is deactivated. Its features keep working through the plugins that include it.', 'xt-framework' ),
				'<strong>' . esc_html( $name ) . '</strong>'
			);
		}

		/**
		 * One shape for the three message formats get_backend_message_output() accepts.
		 *
		 * @param string       $type    Type.
		 * @param string|array $message Message.
		 * @return array
		 */
		private function normalize_message( $type, $message ) {

			$n = array(
				'text'          => '',
				'label'         => $this->notice_label(),
				'icon'          => $this->notice_icon(),
				'plugins'       => array(),
				'actions'       => array(),
				'actions_html'  => '',
				'actions_attrs' => array(),
				'note'          => '',
				'id'            => '',
				'dismissible'   => null,
				'dismiss_label' => '',
				'dismiss_attrs' => array(),
			);

			if ( is_array( $message ) && isset( $message['text'] ) ) {

				foreach ( $n as $key => $default ) {
					if ( isset( $message[ $key ] ) ) {
						$n[ $key ] = is_array( $default ) ? (array) $message[ $key ] : $message[ $key ];
					}
				}
				$n['text']  = (string) $n['text'];
				$n['label'] = (string) $n['label'];
				$n['note']  = (string) $n['note'];
				$n['id']    = (string) $n['id'];

			} elseif ( is_array( $message ) && count( $message ) === 2 ) {

				$values          = array_values( $message );
				$n['text']       = $this->strip_title( (string) $values[0] );
				$n['actions_html'] = (string) $values[1];

			} else {

				$n['text'] = $this->strip_title( (string) $message );
			}

			return $n;
		}

		/**
		 * The plugin's name heads the notice, so a leading `{title}:` goes; a `{title}` inside the
		 * sentence stays as the bold name.
		 *
		 * @param string $text Message.
		 * @return string
		 */
		private function strip_title( $text ) {

			$label = $this->notice_label();

			if ( '' !== $label ) {
				$text = preg_replace( '/^\s*(?:<strong>)?\{title:?\}(?:<\/strong>)?\s*:?\s*/', '', $text );
			}

			$text = str_replace( array( '{title}', '{title:}' ), '<strong>' . esc_html( (string) $this->title ) . '</strong>', $text );

			// A sentence that starts lowercase after the name went ("plugin requires…") reads as a fragment.
			if ( '' !== $label && preg_match( '/^(plugin\s+)/i', $text ) ) {
				$text = '<strong>' . esc_html( (string) $this->title ) . '</strong> ' . $text;
			}

			return trim( $text );
		}

		/**
		 * @return string The name over every notice: the plugin's menu name, else the title.
		 */
		private function notice_label() {

			if ( $this->core && method_exists( $this->core, 'plugin_menu_name' ) && '' !== (string) $this->core->plugin_menu_name() ) {
				return (string) $this->core->plugin_menu_name();
			}

			return (string) $this->title;
		}

		/**
		 * @return string Icon URL.
		 */
		private function notice_icon() {

			if ( $this->core && method_exists( $this->core, 'plugin_icon_url' ) ) {
				return $this->core->plugin_icon_url();
			}

			if ( ! empty( $this->context['icon'] ) ) {
				return $this->context['icon'];
			}

			return xtfw_dir_url( XTFW_DIR . '/assets/images' ) . '/xt-mark.svg';
		}

		/**
		 * 2.x plugins (Ajax Add To Cart) queue "{title}: This plugin can be disabled since it is already
		 * loaded by …" as a plain warning. The framework knows which plugins load it, so it becomes a
		 * structured notice: those plugins as chips and a real "Deactivate" action.
		 *
		 * @param mixed $message Message.
		 * @return array|null Structured message, or null when it is not that notice.
		 */
		private function already_loaded_notice( $message ) {

			if ( ! is_string( $message ) || ! $this->core || ! method_exists( $this->core, 'has_modules' ) || ! $this->core->has_modules() ) {
				return null;
			}

			/* translators: %s: name of the plugin that already loads this one. */
			$format = esc_html__( '{title}: This plugin can be disabled since it is already loaded by %s', 'xt-framework' );
			$parts  = explode( '%s', $format );

			if ( count( $parts ) !== 2 || 0 !== strpos( $message, $parts[0] ) ) {
				return null;
			}

			$by = array();
			foreach ( (array) $this->core->modules()->all( true ) as $module ) {
				if ( ! is_object( $module ) || ! method_exists( $module, 'shared_by' ) ) {
					continue;
				}
				foreach ( (array) $module->shared_by() as $slug => $name ) {
					if ( $slug !== $this->core->plugin_slug() ) {
						$by[ $slug ] = $name;
					}
				}
			}

			if ( empty( $by ) ) {
				return null;
			}

			$instances = array();
			foreach ( XTFW_Framework::instances() as $instance ) {
				$instances[ $instance->plugin_slug() ] = $instance;
			}

			$names = array();
			foreach ( $by as $slug => $name ) {
				$names[] = isset( $instances[ $slug ] ) ? $instances[ $slug ]->plugin_menu_name() : $name;
			}
			$by_names = wp_sprintf( '%l', $names );

			$name     = $this->core->plugin_menu_name();
			$basename = plugin_basename( $this->core->plugin_file() );

			$actions = array();
			$url     = self::deactivate_url( $basename );
			if ( '' !== $url ) {
				$actions[] = array(
					'label'   => __( 'Deactivate', 'xt-framework' ),
					'url'     => $url,
					'primary' => true,
					// Read by admin-notices.js, which deactivates over Ajax; the URL is the no-JavaScript fallback.
					'attrs'   => array(
						'data-xtfw-deactivate' => $basename,
						'data-nonce'           => wp_create_nonce( 'xtfw_deactivate_' . $basename ),
						'data-name'            => $name,
						'data-by'              => $by_names,
						'data-busy'            => __( 'Deactivating…', 'xt-framework' ),
					),
				);
			}
			$actions[] = array(
				'label' => __( 'Keep activated', 'xt-framework' ),
				'url'   => '#',
				'attrs' => array( 'data-xtfw-dismiss' => '1' ),
			);

			return array(
				'id'          => md5( 'already-loaded-' . $this->core->plugin_slug() . '-' . implode( ',', array_keys( $by ) ) ),
				'text'        => sprintf(
					/* translators: 1: plugin name, 2: names of the plugins that include it. */
					esc_html__( '%1$s is already included in %2$s, so you can deactivate it. Its features keep working.', 'xt-framework' ),
					'<strong>' . esc_html( $name ) . '</strong>',
					'<strong>' . esc_html( $by_names ) . '</strong>'
				),
				'label'       => '', // The sentence starts with the name.
				'actions'     => $actions,
				'dismissible' => true,
			);
		}

		/**
		 * Nonce'd link that deactivates a plugin and comes back to this page, or '' when the user
		 * cannot (a network-active plugin is managed from the network's Plugins screen).
		 *
		 * @param string $basename Plugin basename.
		 * @return string URL (not escaped).
		 */
		public static function deactivate_url( $basename ) {

			if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if ( ! current_user_can( 'deactivate_plugin', $basename ) || ( is_multisite() && is_plugin_active_for_network( $basename ) ) ) {
				return '';
			}

			return wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'xtfw_deactivate_plugin',
						'plugin' => rawurlencode( $basename ),
					),
					admin_url( 'admin-post.php' )
				),
				'xtfw_deactivate_' . $basename
			);
		}

		/**
		 * Hooks shared by every notices instance (once per request).
		 */
		private static function hook_actions() {

			if ( self::$actions_hooked ) {
				return;
			}
			self::$actions_hooked = true;

			add_action( 'admin_post_xtfw_deactivate_plugin', array( __CLASS__, 'handle_deactivate' ) );
			add_action( 'wp_ajax_xtfw_deactivate_plugin', array( __CLASS__, 'ajax_deactivate' ) );
			add_action( 'wp_ajax_xtfw_dismiss_notice', array( __CLASS__, 'ajax_dismiss' ) );
			add_action( 'admin_notices', array( __CLASS__, 'render_deactivated_notice' ), 5 );
			add_filter( 'removable_query_args', array( __CLASS__, 'removable_query_args' ) );
			add_action( 'in_admin_header', array( __CLASS__, 'watch_licensing_notices' ) );
		}

		/**
		 * Load the notices' style and script on this screen, just before one is printed.
		 *
		 * @since 3.0.0.61.1
		 */
		public static function print_assets() {

			wp_enqueue_script( self::MESSAGE_ID_GET_NAME );
			wp_enqueue_style( self::MESSAGE_ID_GET_NAME );
			wp_enqueue_style( 'xtfw' );

			// Inside the notification stack the output is collected, not printed: the footer prints the files.
			if ( class_exists( '\\XTFW\\Notices\\Stack' ) && \XTFW\Notices\Stack::collecting() ) {
				return;
			}

			foreach ( array( 'xtfw', self::MESSAGE_ID_GET_NAME ) as $handle ) {
				if ( wp_style_is( $handle, 'registered' ) && ! wp_style_is( $handle, 'done' ) ) {
					wp_print_styles( $handle );
				}
			}
		}

		/**
		 * The licensing service prints its own notices: load the style when one of an XT plugin's is
		 * about to show outside the notification stack.
		 *
		 * @since 3.0.0.61.1
		 */
		public static function watch_licensing_notices() {

			if ( ! class_exists( 'XTFW_Framework' ) || ! method_exists( 'XTFW_Framework', 'loaded_instances' ) ) {
				return;
			}

			foreach ( (array) XTFW_Framework::loaded_instances() as $instance ) {

				$fs = is_object( $instance ) && $instance->is_freemius() ? $instance->access_manager() : null;

				if ( is_object( $fs ) && method_exists( $fs, 'add_filter' ) ) {
					$fs->add_filter(
						'show_admin_notice',
						function ( $show ) {
							if ( true === $show ) {
								self::print_assets();
							}
							return $show;
						},
						30 // After Quiet and the notification stack.
					);
				}
			}
		}

		/**
		 * admin-post: deactivate a plugin from its notice, then go back where the user was.
		 */
		public static function handle_deactivate() {

			$basename = isset( $_GET['plugin'] ) && is_scalar( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : '';

			check_admin_referer( 'xtfw_deactivate_' . $basename );

			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$plugins = get_plugins();

			if ( '' === $basename || ! isset( $plugins[ $basename ] ) || ! current_user_can( 'deactivate_plugin', $basename ) || ( is_multisite() && is_plugin_active_for_network( $basename ) ) ) {
				wp_die( esc_html__( 'You are not allowed to deactivate this plugin.', 'xt-framework' ), 403 );
			}

			deactivate_plugins( $basename );

			$back = wp_get_referer();
			if ( ! $back ) {
				$back = admin_url( 'plugins.php' );
			}

			wp_safe_redirect( add_query_arg( 'xtfw_deactivated', rawurlencode( $basename ), remove_query_arg( 'xtfw_deactivated', $back ) ) );
			exit;
		}

		/**
		 * After handle_deactivate(): say what happened, in the same component.
		 */
		public static function render_deactivated_notice() {

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: names a plugin that is now inactive.
			$basename = isset( $_GET['xtfw_deactivated'] ) && is_scalar( $_GET['xtfw_deactivated'] ) ? sanitize_text_field( wp_unslash( $_GET['xtfw_deactivated'] ) ) : '';

			if ( '' === $basename || ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$plugins = get_plugins();

			if ( ! isset( $plugins[ $basename ] ) || is_plugin_active( $basename ) ) {
				return;
			}

			// The plugins folder, from this framework copy's own location (<plugins>/<plugin>/xt-framework).
			$dir  = trailingslashit( wp_normalize_path( dirname( XTFW_DIR, 2 ) ) ) . dirname( $basename );
			$icon = xtfw_dir_url( XTFW_DIR . '/assets/images' ) . '/xt-mark.svg';
			foreach ( array( 'assets/icon-256x256.png', 'assets/images/icon.png', 'admin/assets/images/icon.png' ) as $rel ) {
				if ( is_readable( $dir . '/' . $rel ) ) {
					$icon = plugins_url( $rel, $basename );
					break;
				}
			}

			$notices = new self( 'xtfw-deactivated', $plugins[ $basename ]['Name'] );
			$notices->set_context( array( 'icon' => $icon ) );

			$message = array(
				'id'          => 'deactivated-' . md5( $basename ),
				'label'       => '',
				'text'        => self::deactivated_text( $plugins[ $basename ]['Name'] ),
				'dismissible' => true,
			);

			if ( ! $notices->to_stack( 'success', $message ) ) {
				self::print_assets();
				echo wp_kses_post( $notices->get_backend_message_output( 'success', $message ) );
			}
		}

		/**
		 * @param string[] $args Query args WordPress removes from the address bar.
		 * @return string[]
		 */
		public static function removable_query_args( $args ) {
			$args[] = 'xtfw_deactivated';
			return $args;
		}

		/**
		 * Attributes as HTML (values escaped).
		 *
		 * @param array $attrs name => value.
		 * @return string
		 */
		private static function html_attrs( array $attrs ) {

			$out = '';
			foreach ( $attrs as $name => $value ) {
				if ( null === $value || false === $value ) {
					continue;
				}
				$value = 'href' === $name ? esc_url( $value ) : esc_attr( $value );
				$out  .= ' ' . preg_replace( '/[^a-z0-9_:-]/i', '', $name ) . '="' . $value . '"';
			}

			return $out;
		}


		/**
		 * get the error or message output for the frontend.
		 *
		 * @param string $type type of message
		 * @param mixed $message Message string or array of 2 strings for left / right columns
		 * @since 1.0
		 */
		public function get_frontend_message_output( $type, $message, $extraClasses = array() ) {

			$classes = array_merge(array('xt-framework-notice'), $extraClasses);

			if ( $this->woocommerce_notices ) {
				$type      = $this->woocommerce_notice_types_map[ $type ];
                $classes[] = 'woocommerce';
                $classes[] = 'woocommerce-' . esc_attr( $type );
			}

            $classes = implode( " ", $classes );

			if(is_array($message) && count($message) === 2) {
				$message_left = $message[0];
				$message_right = $message[1];
				$message = '<div class="xt-framework-notice-col-left">'.$message_left.'</div>';
				$message .= '<div class="xt-framework-notice-col-right">'.$message_right.'</div>';
			}else{
				$message = '<div class="xt-framework-notice-col-full">'.$message.'</div>';
			}

			return '<div class="' . esc_attr( $classes ) . '">' . $message . '</div>';
		}

        public function enqueue_backend_assets() {

            // Registered here, loaded on XT screens and where one of these notices is printed (print_assets()).
            wp_register_style( self::MESSAGE_ID_GET_NAME, xtfw_dir_url( XTFW_DIR_NOTICES_ASSETS ) . '/css/backend-notices.css', array(), XTFW_VERSION );
            wp_register_script( self::MESSAGE_ID_GET_NAME, xtfw_dir_url(XTFW_DIR_NOTICES_ASSETS) . '/js/admin-notices' . XTFW_SCRIPT_SUFFIX . '.js', array( 'jquery', 'wp-a11y' ), XTFW_VERSION, true );

			if ( class_exists( 'XTFW_Framework' ) && XTFW_Framework::is_xt_screen() ) {
				wp_enqueue_style( self::MESSAGE_ID_GET_NAME );
				wp_enqueue_script( self::MESSAGE_ID_GET_NAME );
			}

			// Freemius notices of XT plugins take the same look; the script gives them the plugin's icon.
			if ( ! self::$icons_printed && class_exists( 'XTFW_Framework' ) ) {
				self::$icons_printed = true;
				$icons = array();
				foreach ( (array) ( method_exists( 'XTFW_Framework', 'loaded_instances' ) ? XTFW_Framework::loaded_instances() : XTFW_Framework::instances() ) as $instance ) {
					if ( is_object( $instance ) && method_exists( $instance, 'plugin_icon_url' ) ) {
						$icon                              = $instance->plugin_icon_url();
						$icons[ $instance->plugin_slug() ] = $icon;
						// The licensing service may know the plugin by its WordPress.org slug (…-lite).
						$fs = method_exists( $instance, 'is_freemius' ) && $instance->is_freemius() ? $instance->access_manager() : null;
						if ( is_object( $fs ) && method_exists( $fs, 'get_slug' ) ) {
							$icons[ $fs->get_slug() ] = $icon;
						}
					}
				}
				wp_add_inline_script( self::MESSAGE_ID_GET_NAME, 'window.xtfwNoticeIcons = ' . wp_json_encode( $icons ) . ';', 'before' );

				// Network admin: XT plugins have no network admin pages, so a Freemius link to
				// network/admin.php?page=… only works when Freemius registered that page itself.
				if ( is_multisite() && is_network_admin() ) {
					$this->network_freemius_notices();
				}
				wp_add_inline_script(
					self::MESSAGE_ID_GET_NAME,
					'window.xtfwNotices = ' . wp_json_encode(
						array(
							'ajaxUrl' => admin_url( 'admin-ajax.php' ),
							'nonce'   => wp_create_nonce( 'xtfw_notices' ),
							'error'   => __( 'Something went wrong. Please try again.', 'xt-framework' ),
						)
					) . ';',
					'before'
				);
			}
        }

		/**
		 * Freemius notices of XT plugins in the network admin. Freemius adds network level notices
		 * only while a plugin is network active; they stay stored after a network deactivation and keep
		 * showing (opt-in, trial, activation) with links to network admin pages that do not exist.
		 *
		 * - Not network active: the notices are hidden (nothing in the network admin acts on them).
		 * - Network active, and the linked page is not registered in the network admin: the links go to
		 *   the same page on the main site, where the plugin's settings app runs.
		 */
		private function network_freemius_notices() {

			global $_registered_pages;

			$hide    = array();
			$rewrite = array();

			$loaded = method_exists( 'XTFW_Framework', 'loaded_instances' ) ? XTFW_Framework::loaded_instances() : XTFW_Framework::instances();
			foreach ( (array) $loaded as $instance ) {
				if ( ! is_object( $instance ) || ! method_exists( $instance, 'is_freemius' ) || ! $instance->is_freemius() ) {
					continue;
				}
				$fs    = $instance->access_manager();
				$slugs = array_unique( array_filter( array( $instance->plugin_slug(), is_object( $fs ) && method_exists( $fs, 'get_slug' ) ? $fs->get_slug() : '' ) ) );

				if ( ! $instance->is_network_active() ) {
					$hide = array_merge( $hide, $slugs );
					continue;
				}

				foreach ( $slugs as $slug ) {
					$registered = false;
					foreach ( array_keys( (array) $_registered_pages ) as $hook ) {
						if ( 'toplevel_page_' . $slug === $hook || '_page_' . $slug === substr( $hook, - strlen( '_page_' . $slug ) ) ) {
							$registered = true;
							break;
						}
					}
					if ( ! $registered ) {
						$rewrite[] = $slug;
					}
				}
			}

			if ( ! empty( $hide ) ) {
				$css = implode(
					',',
					array_map(
						function ( $slug ) {
							return '.fs-notice[data-slug="' . esc_attr( $slug ) . '"]';
						},
						array_unique( $hide )
					)
				);
				wp_add_inline_style( self::MESSAGE_ID_GET_NAME, $css . '{display:none !important}' );
			}

			wp_add_inline_script(
				self::MESSAGE_ID_GET_NAME,
				'window.xtfwNoticeNetwork = ' . wp_json_encode(
					array(
						'hide'     => array_values( array_unique( $hide ) ),
						'rewrite'  => array_values( array_unique( $rewrite ) ),
						'network'  => network_admin_url( 'admin.php' ),
						'mainSite' => get_admin_url( get_main_site_id(), 'admin.php' ),
					)
				) . ';',
				'before'
			);
		}

		public function enqueue_frontend_assets() {

			wp_enqueue_style( self::MESSAGE_ID_GET_NAME, xtfw_dir_url( XTFW_DIR_NOTICES_ASSETS ) . '/css/frontend-notices.css', array(), XTFW_VERSION );

			// Same stylesheet and handle, but it only blocks the first paint when this page has a notice
			// to show; otherwise it loads without blocking (notices added later, by Ajax, find it loaded).
			if ( class_exists( '\XTFW\Assets\Styles' ) ) {
				if ( $this->message_count() > 0 ) {
					\XTFW\Assets\Styles::block( self::MESSAGE_ID_GET_NAME );
				} else {
					\XTFW\Assets\Styles::defer( self::MESSAGE_ID_GET_NAME );
				}
			}
		}

		/**
		 * Redirection hook which persists messages into session data.
		 *
		 * @param string $location the URL to redirect to
		 *
		 * @return string the URL to redirect to
		 * @since 1.0
		 */
		public function redirect( $location ) {

			// add the admin message id param to the
			if ( $this->set_messages() ) {
				$location = add_query_arg( self::MESSAGE_ID_GET_NAME, $this->get_message_id(), $location );
			}

			return $location;
		}

        /**
         * Generate a unique id from message content
         *
         * @param string $type the type
         * @param mixed $message the message
         *
         * @return string unique identifier
         * @since 1.0
         */
		public function unique_id($type, $message) {

            return md5($type.'-'.json_encode($message));
        }

        /**
         * Get message classes if exists
         *
         * @param string $unique_id the type
         *
         * @return array unique identifier
         * @since 1.0
         */
        public function get_message_classes($unique_id) {

            return !empty($this->classes[$unique_id]) ? $this->classes[$unique_id] : array();
        }


		/**
		 * Generate a unique id to identify the messages
		 *
		 * @return string unique identifier
		 * @since 1.0
		 */
		private function get_message_id() {

			if ( ! isset( $this->message_id ) ) {
				$this->message_id = __FILE__;
			}

			return wp_create_nonce( $this->message_id );

		}

	}

	// xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
	if ( ! class_exists( 'XT_Framework_Notices', false ) ) {
		class_alias( 'XTFW_Notices', 'XT_Framework_Notices' );
	}
	// xtfw-legacy-alias:end
}