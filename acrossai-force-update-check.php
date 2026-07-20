<?php
/**
 * Plugin Name:       AcrossAI Force Update Check
 * Plugin URI:        https://acrossai.co/
 * Description:       DEV ONLY. Surfaces newly-published WordPress.org plugin versions in the Updates screen during the rollout window by querying the un-gated plugin_information endpoint. Do not use on production sites.
 * Version:           1.0.0
 * Author:            raftaar1191
 * Author URI:        https://profiles.wordpress.org/raftaar1191/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       acrossai-force-update-check
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

namespace AcrossAI\ForceUpdateCheck;

defined( 'ABSPATH' ) || exit;

const CACHE_PREFIX = 'afuc_info_';
const CACHE_TTL    = 30 * MINUTE_IN_SECONDS;

add_filter( 'site_transient_update_plugins', __NAMESPACE__ . '\\inject_updates', 20 );

function inject_updates( $transient ) {
	if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
		return $transient;
	}

	if ( ! is_admin() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return $transient;
	}

	if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
		$transient->response = [];
	}
	if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
		$transient->no_update = [];
	}

	foreach ( $transient->checked as $plugin_file => $installed_version ) {
		if ( isset( $transient->response[ $plugin_file ] ) ) {
			continue;
		}

		$slug = resolve_slug( $plugin_file );
		if ( ! $slug ) {
			continue;
		}

		$info = fetch_info( $slug, $plugin_file );
		if ( ! $info || empty( $info->version ) ) {
			continue;
		}

		if ( version_compare( $info->version, $installed_version, '>' ) ) {
			$transient->response[ $plugin_file ] = build_update_object( $info, $slug, $plugin_file );
			unset( $transient->no_update[ $plugin_file ] );
		}
	}

	return $transient;
}

function resolve_slug( $plugin_file ) {
	$plugin_path = WP_PLUGIN_DIR . '/' . $plugin_file;
	if ( is_readable( $plugin_path ) ) {
		$data = get_file_data( $plugin_path, [ 'UpdateURI' => 'Update URI' ] );
		if ( ! empty( $data['UpdateURI'] ) ) {
			$host = wp_parse_url( $data['UpdateURI'], PHP_URL_HOST );
			if ( $host && stripos( $host, 'wordpress.org' ) === false && stripos( $host, 'w.org' ) === false ) {
				return null;
			}
		}
	}

	$dir = dirname( $plugin_file );
	if ( $dir !== '.' && $dir !== '' && $dir !== '/' ) {
		return $dir;
	}
	return basename( $plugin_file, '.php' );
}

function fetch_info( $slug, $plugin_file ) {
	$cache_key = CACHE_PREFIX . md5( $plugin_file );
	$cached    = get_transient( $cache_key );
	if ( $cached !== false ) {
		return $cached === 'none' ? null : $cached;
	}

	if ( ! function_exists( 'plugins_api' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	}

	$info = plugins_api(
		'plugin_information',
		[
			'slug'   => $slug,
			'fields' => [
				'sections'     => false,
				'screenshots'  => false,
				'reviews'      => false,
				'tags'         => false,
				'contributors' => false,
			],
		]
	);

	if ( is_wp_error( $info ) ) {
		set_transient( $cache_key, 'none', CACHE_TTL );
		return null;
	}

	set_transient( $cache_key, $info, CACHE_TTL );
	return $info;
}

function build_update_object( $info, $slug, $plugin_file ) {
	return (object) [
		'id'           => 'w.org/plugins/' . $slug,
		'slug'         => $slug,
		'plugin'       => $plugin_file,
		'new_version'  => $info->version,
		'url'          => $info->homepage ?? '',
		'package'      => $info->download_link ?? '',
		'icons'        => (array) ( $info->icons ?? [] ),
		'banners'      => (array) ( $info->banners ?? [] ),
		'banners_rtl'  => [],
		'tested'       => $info->tested ?? '',
		'requires_php' => $info->requires_php ?? '',
		'requires'     => $info->requires ?? '',
	];
}

add_action( 'admin_menu', __NAMESPACE__ . '\\register_admin_page' );

function register_admin_page() {
	add_management_page(
		__( 'Force Update Check', 'acrossai-force-update-check' ),
		__( 'Force Update Check', 'acrossai-force-update-check' ),
		'manage_options',
		'acrossai-force-update-check',
		__NAMESPACE__ . '\\render_admin_page'
	);
}

add_action( 'admin_post_afuc_refresh', __NAMESPACE__ . '\\handle_refresh' );

function handle_refresh() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'acrossai-force-update-check' ) );
	}
	check_admin_referer( 'afuc_refresh' );

	purge_cache();
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();

	wp_safe_redirect(
		add_query_arg( 'refreshed', '1', admin_url( 'tools.php?page=acrossai-force-update-check' ) )
	);
	exit;
}

function purge_cache() {
	global $wpdb;
	$like         = $wpdb->esc_like( '_transient_' . CACHE_PREFIX ) . '%';
	$timeout_like = $wpdb->esc_like( '_transient_timeout_' . CACHE_PREFIX ) . '%';
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like,
			$timeout_like
		)
	);
}

function render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$plugins   = get_plugins();
	$transient = get_site_transient( 'update_plugins' );
	// Read-only flash flag from the post-redirect. No state change here — nonce is enforced on the POST handler (afuc_refresh).
	$refreshed = isset( $_GET['refreshed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Force Update Check', 'acrossai-force-update-check' ); ?></h1>

		<?php if ( $refreshed ) : ?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Cache flushed and update check re-run.', 'acrossai-force-update-check' ); ?></p>
			</div>
		<?php endif; ?>

		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Development tool only.', 'acrossai-force-update-check' ); ?></strong>
				<?php esc_html_e( 'Bypasses the WordPress.org 24-hour update rollout hold by querying the un-gated plugin_information endpoint. Do not use on production sites.', 'acrossai-force-update-check' ); ?>
			</p>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin: 1em 0;">
			<input type="hidden" name="action" value="afuc_refresh" />
			<?php wp_nonce_field( 'afuc_refresh' ); ?>
			<?php submit_button( __( 'Refresh now', 'acrossai-force-update-check' ), 'primary', 'submit', false ); ?>
		</form>

		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Plugin', 'acrossai-force-update-check' ); ?></th>
					<th><?php esc_html_e( 'Installed', 'acrossai-force-update-check' ); ?></th>
					<th><?php esc_html_e( 'WP.org latest', 'acrossai-force-update-check' ); ?></th>
					<th><?php esc_html_e( 'Status', 'acrossai-force-update-check' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $plugins as $plugin_file => $plugin_data ) :
					$installed = $plugin_data['Version'];
					$slug      = resolve_slug( $plugin_file );
					$info      = $slug ? fetch_info( $slug, $plugin_file ) : null;
					$latest    = ( $info && ! empty( $info->version ) ) ? $info->version : null;
					$injected  = is_object( $transient ) && isset( $transient->response[ $plugin_file ] );

					if ( ! $slug ) {
						$status = __( 'Custom updater / not WP.org', 'acrossai-force-update-check' );
					} elseif ( ! $latest ) {
						$status = __( 'Not on WP.org', 'acrossai-force-update-check' );
					} elseif ( $injected ) {
						$status = __( 'Update injected', 'acrossai-force-update-check' );
					} elseif ( version_compare( $latest, $installed, '>' ) ) {
						$status = __( 'Newer on WP.org (pending inject)', 'acrossai-force-update-check' );
					} else {
						$status = __( 'Up-to-date', 'acrossai-force-update-check' );
					}
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( $plugin_data['Name'] ); ?></strong><br />
							<code><?php echo esc_html( $plugin_file ); ?></code>
						</td>
						<td><?php echo esc_html( $installed ); ?></td>
						<td><?php echo $latest ? esc_html( $latest ) : '—'; ?></td>
						<td><?php echo esc_html( $status ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}
