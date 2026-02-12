<?php
/**
 * Plugin Name: Video Background + Overlay
 * Description: Uses a full-screen background video with an optional overlay (smoke) video and fallback image behind all site content.
 * Version:     1.2.0
 * Author:      Piotr Kijowski [piotr.kijowski@gmail.com]
 * Author URI:  https://github.com/piotr-kijowski
 * License:     GPL-3.0+
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option keys */
define( 'PP_VBGO_OPT_ENABLED',              'pp_vbgo_enabled' );
define( 'PP_VBGO_OPT_BG_URL',               'pp_vbgo_bg_video_url' );
define( 'PP_VBGO_OPT_OVERLAY_URL',          'pp_vbgo_overlay_video_url' );
define( 'PP_VBGO_OPT_FALLBACK_IMAGE_ID',    'pp_vbgo_fallback_image_id' );
define( 'PP_VBGO_OPT_BG_OPACITY',           'pp_vbgo_bg_opacity' );
define( 'PP_VBGO_OPT_OVERLAY_OPACITY',      'pp_vbgo_overlay_opacity' );
define( 'PP_VBGO_OPT_Z_INDEX',              'pp_vbgo_z_index' );
define( 'PP_VBGO_OPT_BLEND_MODE',           'pp_vbgo_blend_mode' );
define( 'PP_VBGO_OPT_DISABLE_BG_MOBILE',    'pp_vbgo_disable_bg_mobile' );
define( 'PP_VBGO_OPT_DISABLE_OVERLAY_MOBILE','pp_vbgo_disable_overlay_mobile' );
define( 'PP_VBGO_OPT_SCOPE_MODE',           'pp_vbgo_scope_mode' );       // sitewide | post_types | page_ids
define( 'PP_VBGO_OPT_SCOPE_POST_TYPES',     'pp_vbgo_scope_post_types' ); // array
define( 'PP_VBGO_OPT_SCOPE_PAGE_IDS',       'pp_vbgo_scope_page_ids' );   // string "1,2,3"
define( 'PP_VBGO_OPT_PRELOAD_BG',           'pp_vbgo_preload_bg' );       // auto|metadata|none
define( 'PP_VBGO_OPT_PRELOAD_OVERLAY',      'pp_vbgo_preload_overlay' );  // auto|metadata|none
define( 'PP_VBGO_OPT_PLAYBACK_RATE',        'pp_vbgo_playback_rate' );    // float
define( 'PP_VBGO_OPT_PARALLAX',             'pp_vbgo_parallax' );         // float multiplier

/** Per-page override meta */
define( 'PP_VBGO_META_MODE', '_pp_vbgo_mode' ); // inherit|enable|disable

/**
 * Helpers
 */
function pp_vbgo_get_float( $key, $default ) {
	$val = get_option( $key, $default );
	if ( $val === '' || $val === null ) return (float) $default;
	return (float) $val;
}

function pp_vbgo_get_int( $key, $default ) {
	$val = get_option( $key, $default );
	if ( $val === '' || $val === null ) return (int) $default;
	return (int) $val;
}

function pp_vbgo_get_bool( $key, $default = false ) {
	return (bool) get_option( $key, $default ? '1' : '0' );
}

function pp_vbgo_parse_ids( $csv ) {
	$csv = (string) $csv;
	if ( trim( $csv ) === '' ) return array();
	$parts = preg_split( '/\s*,\s*/', trim( $csv ) );
	$ids = array();
	foreach ( $parts as $p ) {
		$id = absint( $p );
		if ( $id ) $ids[] = $id;
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Decide if the effect should run on this request.
 */
function pp_vbgo_is_enabled_for_request() {
	if ( is_admin() ) return false;
	if ( ! pp_vbgo_get_bool( PP_VBGO_OPT_ENABLED, true ) ) return false;

	// Per-page override
	if ( is_singular() ) {
		$post_id = get_queried_object_id();
		if ( $post_id ) {
			$mode = get_post_meta( $post_id, PP_VBGO_META_MODE, true );
			if ( $mode === 'disable' ) return false;
			if ( $mode === 'enable' ) return true;
		}
	}

	$scope = (string) get_option( PP_VBGO_OPT_SCOPE_MODE, 'sitewide' );

	if ( $scope === 'sitewide' ) {
		return true;
	}

	if ( $scope === 'post_types' ) {
		if ( ! is_singular() ) return false;
		$allowed = (array) get_option( PP_VBGO_OPT_SCOPE_POST_TYPES, array() );
		$post_type = get_post_type( get_queried_object_id() );
		return ( $post_type && in_array( $post_type, $allowed, true ) );
	}

	if ( $scope === 'page_ids' ) {
		if ( ! is_singular() ) return false;
		$ids = pp_vbgo_parse_ids( get_option( PP_VBGO_OPT_SCOPE_PAGE_IDS, '' ) );
		return in_array( get_queried_object_id(), $ids, true );
	}

	return true;
}

/**
 * Front-end output (runs once per request).
 */
function pp_vbgo_output() {
	static $done = false;
	if ( $done ) return;
	$done = true;

	if ( ! pp_vbgo_is_enabled_for_request() ) {
		return;
	}

	$bg_url      = (string) get_option( PP_VBGO_OPT_BG_URL, '' );
	$overlay_url = (string) get_option( PP_VBGO_OPT_OVERLAY_URL, '' );

	$fallback_id  = pp_vbgo_get_int( PP_VBGO_OPT_FALLBACK_IMAGE_ID, 0 );
	$fallback_url = $fallback_id ? wp_get_attachment_image_url( $fallback_id, 'full' ) : '';

	$is_mobile = function_exists( 'wp_is_mobile' ) ? wp_is_mobile() : false;
	$disable_bg_mobile      = pp_vbgo_get_bool( PP_VBGO_OPT_DISABLE_BG_MOBILE, false );
	$disable_overlay_mobile = pp_vbgo_get_bool( PP_VBGO_OPT_DISABLE_OVERLAY_MOBILE, false );

	if ( $is_mobile && $disable_bg_mobile ) {
		$bg_url = '';
	}
	if ( $is_mobile && $disable_overlay_mobile ) {
		$overlay_url = '';
	}

	// Nothing to show? bail.
	if ( empty( $bg_url ) && empty( $overlay_url ) && empty( $fallback_url ) ) {
		return;
	}

	$preload_bg      = (string) get_option( PP_VBGO_OPT_PRELOAD_BG, 'metadata' );
	$preload_overlay = (string) get_option( PP_VBGO_OPT_PRELOAD_OVERLAY, 'none' );

	$bg_opacity      = max( 0.0, min( 1.0, pp_vbgo_get_float( PP_VBGO_OPT_BG_OPACITY, 1.0 ) ) );
	$overlay_opacity = max( 0.0, min( 1.0, pp_vbgo_get_float( PP_VBGO_OPT_OVERLAY_OPACITY, 0.03 ) ) );

	?>
	<div class="pp-vbgo" aria-hidden="true" data-playback-rate="<?php echo esc_attr( pp_vbgo_get_float( PP_VBGO_OPT_PLAYBACK_RATE, 1.0 ) ); ?>" data-parallax="<?php echo esc_attr( pp_vbgo_get_float( PP_VBGO_OPT_PARALLAX, 0.0 ) ); ?>">
		<?php if ( $fallback_url ) : ?>
			<div class="pp-vbgo__fallback" style="background-image:url('<?php echo esc_url( $fallback_url ); ?>');"></div>
		<?php endif; ?>

		<?php if ( ! empty( $bg_url ) ) : ?>
			<video
				class="pp-vbgo__video pp-vbgo__video--bg"
				src="<?php echo esc_url( $bg_url ); ?>"
				autoplay muted loop playsinline
				preload="<?php echo esc_attr( $preload_bg ); ?>"
				style="opacity:<?php echo esc_attr( $bg_opacity ); ?>"
			></video>
		<?php endif; ?>

		<?php if ( ! empty( $overlay_url ) ) : ?>
			<video
				class="pp-vbgo__video pp-vbgo__video--overlay"
				src="<?php echo esc_url( $overlay_url ); ?>"
				autoplay muted loop playsinline
				preload="<?php echo esc_attr( $preload_overlay ); ?>"
				style="opacity:<?php echo esc_attr( $overlay_opacity ); ?>"
			></video>
		<?php endif; ?>
	</div>
	<?php
}
add_action( 'wp_body_open', 'pp_vbgo_output' );
add_action( 'wp_footer', 'pp_vbgo_output' ); // fallback for themes without wp_body_open

/**
 * Front-end CSS (inline, only when enabled for request).
 */
function pp_vbgo_css() {
	if ( ! pp_vbgo_is_enabled_for_request() ) return;

	$z_index   = pp_vbgo_get_int( PP_VBGO_OPT_Z_INDEX, -1 );
	$blend     = (string) get_option( PP_VBGO_OPT_BLEND_MODE, 'screen' );
	$blend     = preg_replace( '/[^a-z\-]/', '', strtolower( $blend ) );
	$allowed   = array( 'normal', 'screen', 'overlay', 'lighten', 'soft-light' );
	if ( ! in_array( $blend, $allowed, true ) ) $blend = 'screen';
	?>
	<style id="pp-vbgo-css">
		.pp-vbgo{
			position: fixed;
			inset: 0;
			z-index: <?php echo (int) $z_index; ?>;
			pointer-events: none;
			overflow: hidden;
			background: #000;
		}
		.pp-vbgo__fallback{
			position:absolute;
			inset:0;
			background-size: cover;
			background-position: center;
			background-repeat: no-repeat;
			transform: translateZ(0);
		}
		.pp-vbgo__video{
			position:absolute;
			inset:0;
			width:100%;
			height:100%;
			object-fit:cover;
			transform: translateZ(0);
		}
		.pp-vbgo__video--overlay{
			mix-blend-mode: <?php echo esc_html( $blend ); ?>;
		}
	</style>
	<?php
}
add_action( 'wp_head', 'pp_vbgo_css', 30 );

/**
 * Front-end JS: playback rate + optional parallax (only when needed).
 */
function pp_vbgo_js() {
	if ( ! pp_vbgo_is_enabled_for_request() ) return;

	$rate    = pp_vbgo_get_float( PP_VBGO_OPT_PLAYBACK_RATE, 1.0 );
	$par     = pp_vbgo_get_float( PP_VBGO_OPT_PARALLAX, 0.0 );

	if ( abs( $rate - 1.0 ) < 0.0001 && abs( $par ) < 0.0001 ) {
		return; // no JS needed
	}
	?>
	<script id="pp-vbgo-js">
	(function(){
		function ready(fn){ if(document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn); }

		ready(function(){
			var root = document.querySelector('.pp-vbgo');
			if(!root) return;

			var rate = parseFloat(root.getAttribute('data-playback-rate') || '1') || 1;
			var par  = parseFloat(root.getAttribute('data-parallax') || '0') || 0;

			if (rate && Math.abs(rate - 1) > 0.0001) {
				root.querySelectorAll('video').forEach(function(v){
					try { v.playbackRate = rate; } catch(e){}
				});
			}

			if (par && Math.abs(par) > 0.0001) {
				var ticking = false;
				var lastY = 0;

				function apply(){
					ticking = false;
					var y = lastY * par;
					// translate both fallback + videos for consistent depth
					root.querySelectorAll('.pp-vbgo__fallback, .pp-vbgo__video').forEach(function(el){
						el.style.transform = 'translate3d(0,' + y.toFixed(2) + 'px,0)';
					});
				}

				window.addEventListener('scroll', function(){
					lastY = window.scrollY || window.pageYOffset || 0;
					if (!ticking) {
						ticking = true;
						window.requestAnimationFrame(apply);
					}
				}, { passive:true });

				// initial
				lastY = window.scrollY || window.pageYOffset || 0;
				apply();
			}
		});
	})();
	</script>
	<?php
}
add_action( 'wp_footer', 'pp_vbgo_js', 40 );

/**
 * -------------------------
 * Admin Settings (wp-admin)
 * -------------------------
 */
add_action( 'admin_menu', function () {
	add_options_page(
		'Video Background + Overlay',
		'Video Background + Overlay',
		'manage_options',
		'pp-video-bg-overlay',
		'pp_vbgo_render_settings_page'
	);
} );

add_action( 'admin_init', function () {

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_ENABLED, array(
		'type'              => 'boolean',
		'sanitize_callback' => function( $v ){ return $v ? '1' : '0'; },
		'default'           => '1',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_BG_URL, array(
		'type'              => 'string',
		'sanitize_callback' => 'esc_url_raw',
		'default'           => '',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_OVERLAY_URL, array(
		'type'              => 'string',
		'sanitize_callback' => 'esc_url_raw',
		'default'           => '',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_FALLBACK_IMAGE_ID, array(
		'type'              => 'integer',
		'sanitize_callback' => 'absint',
		'default'           => 0,
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_BG_OPACITY, array(
		'type'              => 'number',
		'sanitize_callback' => function( $v ){ return (string) max( 0, min( 1, floatval( $v ) ) ); },
		'default'           => '1',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_OVERLAY_OPACITY, array(
		'type'              => 'number',
		'sanitize_callback' => function( $v ){ return (string) max( 0, min( 1, floatval( $v ) ) ); },
		'default'           => '0.03',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_Z_INDEX, array(
		'type'              => 'integer',
		'sanitize_callback' => 'intval',
		'default'           => -1,
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_BLEND_MODE, array(
		'type'              => 'string',
		'sanitize_callback' => function( $v ){
			$v = preg_replace( '/[^a-z\-]/', '', strtolower( (string) $v ) );
			$allowed = array( 'normal', 'screen', 'overlay', 'lighten', 'soft-light' );
			return in_array( $v, $allowed, true ) ? $v : 'screen';
		},
		'default'           => 'screen',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_DISABLE_BG_MOBILE, array(
		'type'              => 'boolean',
		'sanitize_callback' => function( $v ){ return $v ? '1' : '0'; },
		'default'           => '0',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_DISABLE_OVERLAY_MOBILE, array(
		'type'              => 'boolean',
		'sanitize_callback' => function( $v ){ return $v ? '1' : '0'; },
		'default'           => '0',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_SCOPE_MODE, array(
		'type'              => 'string',
		'sanitize_callback' => function( $v ){
			$v = (string) $v;
			return in_array( $v, array( 'sitewide', 'post_types', 'page_ids' ), true ) ? $v : 'sitewide';
		},
		'default'           => 'sitewide',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_SCOPE_POST_TYPES, array(
		'type'              => 'array',
		'sanitize_callback' => function( $v ){
			$v = is_array( $v ) ? $v : array();
			return array_values( array_filter( array_map( 'sanitize_key', $v ) ) );
		},
		'default'           => array(),
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_SCOPE_PAGE_IDS, array(
		'type'              => 'string',
		'sanitize_callback' => function( $v ){
			$ids = pp_vbgo_parse_ids( $v );
			return implode( ',', $ids );
		},
		'default'           => '',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_PRELOAD_BG, array(
		'type'              => 'string',
		'sanitize_callback' => function( $v ){
			return in_array( $v, array( 'auto', 'metadata', 'none' ), true ) ? $v : 'metadata';
		},
		'default'           => 'metadata',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_PRELOAD_OVERLAY, array(
		'type'              => 'string',
		'sanitize_callback' => function( $v ){
			return in_array( $v, array( 'auto', 'metadata', 'none' ), true ) ? $v : 'none';
		},
		'default'           => 'none',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_PLAYBACK_RATE, array(
		'type'              => 'number',
		'sanitize_callback' => function( $v ){
			$v = floatval( $v );
			if ( $v < 0.25 ) $v = 0.25;
			if ( $v > 2.0 ) $v = 2.0;
			return (string) $v;
		},
		'default'           => '1',
	) );

	register_setting( 'pp_vbgo_settings', PP_VBGO_OPT_PARALLAX, array(
		'type'              => 'number',
		'sanitize_callback' => function( $v ){
			$v = floatval( $v );
			if ( $v < -0.5 ) $v = -0.5;
			if ( $v > 0.5 ) $v = 0.5;
			return (string) $v;
		},
		'default'           => '0',
	) );

	add_settings_section(
		'pp_vbgo_main_section',
		'Video Background + Overlay Settings',
		function () {
			echo '<p>Configure your background layer, overlay, and performance / scope controls.</p>';
		},
		'pp_vbgo_settings_page'
	);

	add_settings_field( PP_VBGO_OPT_ENABLED, 'Enable', 'pp_vbgo_field_enabled', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_BG_URL, 'Background video', 'pp_vbgo_field_bg_video', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_OVERLAY_URL, 'Overlay video (smoke)', 'pp_vbgo_field_overlay_video', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_FALLBACK_IMAGE_ID, 'Fallback background image', 'pp_vbgo_field_fallback_image', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );

	add_settings_field( PP_VBGO_OPT_BG_OPACITY, 'Background opacity', 'pp_vbgo_field_bg_opacity', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_OVERLAY_OPACITY, 'Overlay opacity', 'pp_vbgo_field_overlay_opacity', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_Z_INDEX, 'Z-index', 'pp_vbgo_field_z_index', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_BLEND_MODE, 'Overlay blend mode', 'pp_vbgo_field_blend_mode', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );

	add_settings_field( PP_VBGO_OPT_DISABLE_BG_MOBILE, 'Mobile: disable background video', 'pp_vbgo_field_disable_bg_mobile', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_DISABLE_OVERLAY_MOBILE, 'Mobile: disable overlay video', 'pp_vbgo_field_disable_overlay_mobile', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );

	add_settings_field( PP_VBGO_OPT_SCOPE_MODE, 'Where to run', 'pp_vbgo_field_scope_mode', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_SCOPE_POST_TYPES, 'Allowed post types', 'pp_vbgo_field_scope_post_types', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_SCOPE_PAGE_IDS, 'Allowed page IDs', 'pp_vbgo_field_scope_page_ids', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );

	add_settings_field( PP_VBGO_OPT_PRELOAD_BG, 'Background preload', 'pp_vbgo_field_preload_bg', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_PRELOAD_OVERLAY, 'Overlay preload', 'pp_vbgo_field_preload_overlay', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );

	add_settings_field( PP_VBGO_OPT_PLAYBACK_RATE, 'Playback speed', 'pp_vbgo_field_playback_rate', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
	add_settings_field( PP_VBGO_OPT_PARALLAX, 'Parallax scroll multiplier', 'pp_vbgo_field_parallax', 'pp_vbgo_settings_page', 'pp_vbgo_main_section' );
} );

/**
 * Admin scripts: media pickers (video + image).
 */
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( $hook !== 'settings_page_pp-video-bg-overlay' ) return;

	wp_enqueue_media();
	wp_enqueue_script( 'jquery' );

	$js = <<<JS
(function($){
  function pickMedia(btn, input, type){
    $(document).on('click', btn, function(e){
      e.preventDefault();
      const frame = wp.media({
        title: 'Select a file',
        library: { type: type },
        button: { text: 'Use this file' },
        multiple: false
      });
      frame.on('select', function(){
        const a = frame.state().get('selection').first().toJSON();
        if (!a) return;

        // For images, store attachment ID (safer than URL).
        if (type === 'image') {
          $(input).val(a.id || '').trigger('change');
          $('#pp_vbgo_fallback_preview').attr('src', (a.url || '')).toggle(!!a.url);
        } else {
          $(input).val(a.url || '').trigger('change');
        }
      });
      frame.open();
    });
  }

  pickMedia('#pp_vbgo_pick_bg_video', '#pp_vbgo_bg_video_url', 'video');
  pickMedia('#pp_vbgo_pick_overlay_video', '#pp_vbgo_overlay_video_url', 'video');
  pickMedia('#pp_vbgo_pick_fallback_image', '#pp_vbgo_fallback_image_id', 'image');

  $(document).on('click', '#pp_vbgo_clear_bg_video', function(e){ e.preventDefault(); $('#pp_vbgo_bg_video_url').val(''); });
  $(document).on('click', '#pp_vbgo_clear_overlay_video', function(e){ e.preventDefault(); $('#pp_vbgo_overlay_video_url').val(''); });
  $(document).on('click', '#pp_vbgo_clear_fallback_image', function(e){
    e.preventDefault();
    $('#pp_vbgo_fallback_image_id').val('');
    $('#pp_vbgo_fallback_preview').attr('src','').hide();
  });

  function toggleScope(){
    var mode = $('#pp_vbgo_scope_mode').val();
    $('.pp-vbgo-scope-row').hide();
    if (mode === 'post_types') $('.pp-vbgo-scope-posttypes').show();
    if (mode === 'page_ids') $('.pp-vbgo-scope-pageids').show();
  }
  $(document).on('change', '#pp_vbgo_scope_mode', toggleScope);
  $(toggleScope);
})(jQuery);
JS;

	wp_add_inline_script( 'jquery', $js );
} );

/**
 * Per-page override meta box.
 */
add_action( 'add_meta_boxes', function () {
	$post_types = get_post_types( array( 'public' => true ), 'names' );
	foreach ( $post_types as $pt ) {
		add_meta_box(
			'pp_vbgo_metabox',
			'Video Background + Overlay',
			'pp_vbgo_render_metabox',
			$pt,
			'side',
			'default'
		);
	}
} );

function pp_vbgo_render_metabox( $post ) {
	wp_nonce_field( 'pp_vbgo_save_metabox', 'pp_vbgo_metabox_nonce' );
	$mode = get_post_meta( $post->ID, PP_VBGO_META_MODE, true );
	if ( ! in_array( $mode, array( 'inherit', 'enable', 'disable' ), true ) ) {
		$mode = 'inherit';
	}
	?>
	<p><label for="pp_vbgo_mode"><strong>Per-page override</strong></label></p>
	<select name="pp_vbgo_mode" id="pp_vbgo_mode" style="width:100%;">
		<option value="inherit" <?php selected( $mode, 'inherit' ); ?>>Inherit global settings</option>
		<option value="enable" <?php selected( $mode, 'enable' ); ?>>Force enable on this page</option>
		<option value="disable" <?php selected( $mode, 'disable' ); ?>>Force disable on this page</option>
	</select>
	<p class="description" style="margin-top:8px;">Use this to override the global scope rules for this specific post/page.</p>
	<?php
}

add_action( 'save_post', function ( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
	if ( ! isset( $_POST['pp_vbgo_metabox_nonce'] ) || ! wp_verify_nonce( $_POST['pp_vbgo_metabox_nonce'], 'pp_vbgo_save_metabox' ) ) return;
	if ( ! current_user_can( 'edit_post', $post_id ) ) return;

	$mode = isset( $_POST['pp_vbgo_mode'] ) ? (string) $_POST['pp_vbgo_mode'] : 'inherit';
	if ( ! in_array( $mode, array( 'inherit', 'enable', 'disable' ), true ) ) $mode = 'inherit';

	if ( $mode === 'inherit' ) {
		delete_post_meta( $post_id, PP_VBGO_META_MODE );
	} else {
		update_post_meta( $post_id, PP_VBGO_META_MODE, $mode );
	}
} );

/**
 * Render settings page + fields
 */
function pp_vbgo_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) return;
	?>
	<div class="wrap">
		<h1>Video Background + Overlay</h1>
		<form method="post" action="options.php">
			<?php
			settings_fields( 'pp_vbgo_settings' );
			do_settings_sections( 'pp_vbgo_settings_page' );
			submit_button();
			?>
		</form>
	</div>
	<?php
}

function pp_vbgo_field_enabled() {
	$val = pp_vbgo_get_bool( PP_VBGO_OPT_ENABLED, true );
	?>
	<label>
		<input type="checkbox" name="<?php echo esc_attr( PP_VBGO_OPT_ENABLED ); ?>" value="1" <?php checked( $val ); ?> />
		Enable video background/overlay
	</label>
	<?php
}

function pp_vbgo_field_bg_video() {
	$val = esc_url( get_option( PP_VBGO_OPT_BG_URL, '' ) );
	?>
	<div style="max-width:720px;">
		<input type="url" id="pp_vbgo_bg_video_url" name="<?php echo esc_attr( PP_VBGO_OPT_BG_URL ); ?>" value="<?php echo $val; ?>" class="regular-text" placeholder="https://.../background.mp4" />
		<p style="margin-top:8px;">
			<button type="button" class="button" id="pp_vbgo_pick_bg_video">Select from Media Library</button>
			<button type="button" class="button button-secondary" id="pp_vbgo_clear_bg_video">Clear</button>
		</p>
		<?php if ( $val ) : ?>
			<video controls style="width:100%;max-width:720px;height:auto;border:1px solid #dcdcde;border-radius:6px;">
				<source src="<?php echo esc_url( $val ); ?>">
			</video>
		<?php endif; ?>
	</div>
	<?php
}

function pp_vbgo_field_overlay_video() {
	$val = esc_url( get_option( PP_VBGO_OPT_OVERLAY_URL, '' ) );
	?>
	<div style="max-width:720px;">
		<input type="url" id="pp_vbgo_overlay_video_url" name="<?php echo esc_attr( PP_VBGO_OPT_OVERLAY_URL ); ?>" value="<?php echo $val; ?>" class="regular-text" placeholder="https://.../overlay.webm" />
		<p style="margin-top:8px;">
			<button type="button" class="button" id="pp_vbgo_pick_overlay_video">Select from Media Library</button>
			<button type="button" class="button button-secondary" id="pp_vbgo_clear_overlay_video">Clear</button>
		</p>
		<?php if ( $val ) : ?>
			<video controls style="width:100%;max-width:720px;height:auto;border:1px solid #dcdcde;border-radius:6px;">
				<source src="<?php echo esc_url( $val ); ?>">
			</video>
		<?php endif; ?>
		<p class="description">Tip: For transparency, WebM with alpha is usually the safe option.</p>
	</div>
	<?php
}

function pp_vbgo_field_fallback_image() {
	$id  = pp_vbgo_get_int( PP_VBGO_OPT_FALLBACK_IMAGE_ID, 0 );
	$url = $id ? wp_get_attachment_image_url( $id, 'large' ) : '';
	?>
	<div style="max-width:720px;">
		<input type="hidden" id="pp_vbgo_fallback_image_id" name="<?php echo esc_attr( PP_VBGO_OPT_FALLBACK_IMAGE_ID ); ?>" value="<?php echo esc_attr( $id ); ?>" />
		<p style="margin-top:0;">
			<button type="button" class="button" id="pp_vbgo_pick_fallback_image">Select image</button>
			<button type="button" class="button button-secondary" id="pp_vbgo_clear_fallback_image">Clear</button>
		</p>
		<img id="pp_vbgo_fallback_preview" src="<?php echo esc_url( $url ); ?>" style="max-width:720px;width:100%;height:auto;border:1px solid #dcdcde;border-radius:6px;<?php echo $url ? '' : 'display:none;'; ?>" alt="" />
		<p class="description">Used when video is disabled / not supported, and recommended for mobile if you disable video.</p>
	</div>
	<?php
}

function pp_vbgo_field_bg_opacity() {
	$val = pp_vbgo_get_float( PP_VBGO_OPT_BG_OPACITY, 1.0 );
	?>
	<input type="number" step="0.01" min="0" max="1" name="<?php echo esc_attr( PP_VBGO_OPT_BG_OPACITY ); ?>" value="<?php echo esc_attr( $val ); ?>" />
	<p class="description">0 = invisible, 1 = fully visible.</p>
	<?php
}

function pp_vbgo_field_overlay_opacity() {
	$val = pp_vbgo_get_float( PP_VBGO_OPT_OVERLAY_OPACITY, 0.03 );
	?>
	<input type="number" step="0.01" min="0" max="1" name="<?php echo esc_attr( PP_VBGO_OPT_OVERLAY_OPACITY ); ?>" value="<?php echo esc_attr( $val ); ?>" />
	<p class="description">Start low (0.03-0.08). Smoke gets obnoxious fast.</p>
	<?php
}

function pp_vbgo_field_z_index() {
	$val = pp_vbgo_get_int( PP_VBGO_OPT_Z_INDEX, -1 );
	?>
	<input type="number" step="1" name="<?php echo esc_attr( PP_VBGO_OPT_Z_INDEX ); ?>" value="<?php echo esc_attr( $val ); ?>" />
	<p class="description">Default -1 (behind everything). If your theme is weird, set to 0 and adjust.</p>
	<?php
}

function pp_vbgo_field_blend_mode() {
	$val = (string) get_option( PP_VBGO_OPT_BLEND_MODE, 'screen' );
	$modes = array( 'normal', 'screen', 'overlay', 'lighten', 'soft-light' );
	?>
	<select name="<?php echo esc_attr( PP_VBGO_OPT_BLEND_MODE ); ?>">
		<?php foreach ( $modes as $m ) : ?>
			<option value="<?php echo esc_attr( $m ); ?>" <?php selected( $val, $m ); ?>><?php echo esc_html( $m ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}

function pp_vbgo_field_disable_bg_mobile() {
	$val = pp_vbgo_get_bool( PP_VBGO_OPT_DISABLE_BG_MOBILE, false );
	?>
	<label><input type="checkbox" name="<?php echo esc_attr( PP_VBGO_OPT_DISABLE_BG_MOBILE ); ?>" value="1" <?php checked( $val ); ?> /> Disable background video on mobile</label>
	<?php
}

function pp_vbgo_field_disable_overlay_mobile() {
	$val = pp_vbgo_get_bool( PP_VBGO_OPT_DISABLE_OVERLAY_MOBILE, false );
	?>
	<label><input type="checkbox" name="<?php echo esc_attr( PP_VBGO_OPT_DISABLE_OVERLAY_MOBILE ); ?>" value="1" <?php checked( $val ); ?> /> Disable overlay video on mobile</label>
	<?php
}

function pp_vbgo_field_scope_mode() {
	$val = (string) get_option( PP_VBGO_OPT_SCOPE_MODE, 'sitewide' );
	?>
	<select id="pp_vbgo_scope_mode" name="<?php echo esc_attr( PP_VBGO_OPT_SCOPE_MODE ); ?>">
		<option value="sitewide" <?php selected( $val, 'sitewide' ); ?>>Site-wide (all front-end pages)</option>
		<option value="post_types" <?php selected( $val, 'post_types' ); ?>>Only on selected post types</option>
		<option value="page_ids" <?php selected( $val, 'page_ids' ); ?>>Only on specific pages (IDs)</option>
	</select>
	<p class="description">Per-page override in the editor can force-enable or force-disable any page.</p>
	<?php
}

function pp_vbgo_field_scope_post_types() {
	$current = (array) get_option( PP_VBGO_OPT_SCOPE_POST_TYPES, array() );
	$post_types = get_post_types( array( 'public' => true ), 'objects' );
	?>
	<div class="pp-vbgo-scope-row pp-vbgo-scope-posttypes" style="margin-top:6px;">
		<?php foreach ( $post_types as $pt ) : ?>
			<label style="display:block;margin:2px 0;">
				<input type="checkbox" name="<?php echo esc_attr( PP_VBGO_OPT_SCOPE_POST_TYPES ); ?>[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, $current, true ) ); ?> />
				<?php echo esc_html( $pt->labels->singular_name ); ?> (<?php echo esc_html( $pt->name ); ?>)
			</label>
		<?php endforeach; ?>
		<p class="description">Only used when "Where to run" is set to "Only on selected post types".</p>
	</div>
	<?php
}

function pp_vbgo_field_scope_page_ids() {
	$val = (string) get_option( PP_VBGO_OPT_SCOPE_PAGE_IDS, '' );
	?>
	<div class="pp-vbgo-scope-row pp-vbgo-scope-pageids" style="margin-top:6px;">
		<input type="text" class="regular-text" name="<?php echo esc_attr( PP_VBGO_OPT_SCOPE_PAGE_IDS ); ?>" value="<?php echo esc_attr( $val ); ?>" placeholder="e.g. 12,34,56" />
		<p class="description">Only used when "Where to run" is set to "Only on specific pages (IDs)".</p>
	</div>
	<?php
}

function pp_vbgo_field_preload_bg() {
	$val = (string) get_option( PP_VBGO_OPT_PRELOAD_BG, 'metadata' );
	?>
	<select name="<?php echo esc_attr( PP_VBGO_OPT_PRELOAD_BG ); ?>">
		<option value="auto" <?php selected( $val, 'auto' ); ?>>auto</option>
		<option value="metadata" <?php selected( $val, 'metadata' ); ?>>metadata</option>
		<option value="none" <?php selected( $val, 'none' ); ?>>none</option>
	</select>
	<?php
}

function pp_vbgo_field_preload_overlay() {
	$val = (string) get_option( PP_VBGO_OPT_PRELOAD_OVERLAY, 'none' );
	?>
	<select name="<?php echo esc_attr( PP_VBGO_OPT_PRELOAD_OVERLAY ); ?>">
		<option value="auto" <?php selected( $val, 'auto' ); ?>>auto</option>
		<option value="metadata" <?php selected( $val, 'metadata' ); ?>>metadata</option>
		<option value="none" <?php selected( $val, 'none' ); ?>>none</option>
	</select>
	<?php
}

function pp_vbgo_field_playback_rate() {
	$val = pp_vbgo_get_float( PP_VBGO_OPT_PLAYBACK_RATE, 1.0 );
	?>
	<input type="number" step="0.05" min="0.25" max="2" name="<?php echo esc_attr( PP_VBGO_OPT_PLAYBACK_RATE ); ?>" value="<?php echo esc_attr( $val ); ?>" />
	<p class="description">1 = normal speed. Only loads small JS when not 1.</p>
	<?php
}

function pp_vbgo_field_parallax() {
	$val = pp_vbgo_get_float( PP_VBGO_OPT_PARALLAX, 0.0 );
	?>
	<input type="number" step="0.01" min="-0.5" max="0.5" name="<?php echo esc_attr( PP_VBGO_OPT_PARALLAX ); ?>" value="<?php echo esc_attr( $val ); ?>" />
	<p class="description">0 disables. Example: 0.05 = subtle parallax. Negative reverses direction.</p>
	<?php
}
