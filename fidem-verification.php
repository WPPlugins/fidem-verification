<?php
/**
 * Plugin Name:       Fidem: AI Agent Check for WooCommerce
 * Plugin URI:        https://fidemcheck.com/para-tiendas.html
 * Description:       Free report on whether an AI agent can buy in your shop. Verify your shop with Fidem without touching DNS: proves you control the domain, links your signed Merchant Verification File (MVF) and shows the Fidem seal only while your shop is verified. Works with WooCommerce and any WordPress site.
 * Version:           0.4.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Fidem
 * Author URI:        https://fidemcheck.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fidem-verification
 * Domain Path:       /languages
 *
 * What it does, and nothing else:
 *   1. Serves /.well-known/fidem-verification.txt with your sign-up code, so Fidem can check that the domain is yours.
 *   2. Redirects /.well-known/merchant-verification.json to your signed file at fidemcheck.com (delegated hosting, MVF section 3),
 *      so AI agents find it on your own domain and Fidem can renew it without touching your site.
 *      Serves /.well-known/merchant-identity.json directly from your site (IETF draft-anders-merchant-identity-assertions, which
 *      does not allow redirects), from a copy kept in your database. It authorizes Fidem as the issuer with a delegation document
 *      (/.well-known/mia-delegation.json) signed by a key that only your site holds (/.well-known/mia-keys.json), so you do
 *      not need another DNS record.
 *   3. Optionally shows the Fidem seal in the footer, or wherever you put the [fidem_sello] shortcode, only while Fidem says
 *      your shop is verified. The status is refreshed in the background about once an hour; your pages never wait for Fidem.
 *   4. On the settings page, a free report on whether an AI agent can buy in your shop, only when you press the button.
 * It sends nothing about your customers or orders to anyone. The only outgoing requests are the public status lookup of your own
 * domain (https://fidemcheck.com/v/<your domain>) and, when you ask for it, the free report of your own domain.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FIDEM_VERSION', '0.4.2' );
define( 'FIDEM_HOST', 'fidemcheck.com' );

/** Host of this site, without www. */
function fidem_dominio() {
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	// Solo un nombre de dominio o una IP válidos: si la dirección del sitio está mal configurada, el plugin no redirige a ningún sitio.
	return preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host ) ? $host : '';
}

/** The sign-up code, or '' if it is not valid. */
function fidem_codigo() {
	$c = (string) get_option( 'fidem_codigo', '' );
	return preg_match( '/^fidem-[0-9a-f]{20}$/', $c ) ? $c : '';
}

/** Path of the current request, without query string. */
function fidem_ruta( $uri ) {
	$p = (string) wp_parse_url( (string) $uri, PHP_URL_PATH );
	return '/' . ltrim( $p, '/' );
}

/**
 * Answers the two /.well-known paths before WordPress builds a page. Returns what it did ('txt', 'mvf' or '') so it can be tested.
 * $salir = false lets the tests call it without exiting.
 */
function fidem_responde( $uri, $salir = true ) {
	$ruta = fidem_ruta( $uri );
	if ( '/.well-known/fidem-verification.txt' === $ruta || '/.well-known/fidem-verificacion.txt' === $ruta ) {
		$codigo = fidem_codigo();
		if ( '' === $codigo ) {
			return '';
		}
		if ( $salir ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Cache-Control: no-store' );
			echo 'fidem-verification=' . esc_html( $codigo ) . "\n";
			exit;
		}
		return 'txt';
	}
	$mia = fidem_responde_mia( $ruta, $salir );
	if ( '' !== $mia ) {
		return $mia;
	}
	if ( '/.well-known/merchant-verification.json' === $ruta && get_option( 'fidem_enlazar', '1' ) === '1' && '' !== fidem_dominio() ) {
		$destino = 'https://' . FIDEM_HOST . '/v/' . rawurlencode( fidem_dominio() ) . '/merchant-verification.json';
		if ( $salir ) {
			header( 'Cache-Control: max-age=300' );
			wp_redirect( $destino, 302, 'Fidem' ); // phpcs:ignore WordPress.Security.SafeRedirect -- the MVF standard requires a redirect to the issuer
			exit;
		}
		return 'mvf';
	}
	return '';
}

add_action(
	'parse_request',
	function () {
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			fidem_responde( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
		}
	},
	0
);

/*
 * IETF draft-anders-merchant-identity-assertions-01 (MIA). Fidem signs the assertion; this site serves it from its own domain
 * without a redirect, and authorizes Fidem with a delegation document (MIDD, section 8.2 b) signed by a key of this site.
 */
define( 'FIDEM_MIDD_DIAS', 90 );

/** Host of the current request (with www if the visitor used it), only if it is this site's domain or its www. */
function fidem_host() {
	$d = fidem_dominio();
	$h = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( preg_replace( '/:\d+$/', '', sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) ) : '';
	return ( '' !== $d && ( $h === $d || $h === 'www.' . $d ) ) ? $h : $d;
}

/** RFC 3339 in UTC, as MIA uses it. */
function fidem_ahora( $mas = 0 ) {
	return gmdate( 'Y-m-d\TH:i:s\Z', time() + $mas );
}

/** RFC 8785 (JCS) for the flat objects this plugin signs: keys sorted, no spaces, no escaped slashes or Unicode. */
function fidem_jcs( $obj ) {
	ksort( $obj, SORT_STRING );
	return wp_json_encode( $obj, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

function fidem_b64u( $b ) {
	return rtrim( strtr( base64_encode( $b ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url of a signature, as the standard requires
}

/** This site's own signing key (Ed25519), created once. Only used to sign the delegation to Fidem. */
function fidem_clave_tienda() {
	if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) {
		return null;
	}
	$k = get_option( 'fidem_clave', array() );
	if ( ! is_array( $k ) || empty( $k['sk'] ) || empty( $k['kid'] ) ) {
		$par = sodium_crypto_sign_keypair();
		$k   = array(
			'kid' => 'tienda-' . gmdate( 'Ymd' ),
			'sk'  => base64_encode( sodium_crypto_sign_secretkey( $par ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- storing a binary key
			'pk'  => fidem_b64u( sodium_crypto_sign_publickey( $par ) ),
		);
		update_option( 'fidem_clave', $k, false );
	}
	return $k;
}

/** The delegation document for $host: authorizes fidemcheck.com to issue this site's MIA. Kept, and signed again near expiry. */
function fidem_midd( $host ) {
	$k = fidem_clave_tienda();
	if ( null === $k ) {
		return '';
	}
	$todos = get_option( 'fidem_midd', array() );
	$todos = is_array( $todos ) ? $todos : array();
	$m     = isset( $todos[ $host ] ) ? json_decode( $todos[ $host ], true ) : null;
	if ( is_array( $m ) && isset( $m['expiresAt'] ) && $m['expiresAt'] > fidem_ahora( 30 * DAY_IN_SECONDS ) ) {
		return $todos[ $host ];
	}
	$claims          = array(
		'version'          => 1,
		'type'             => 'MerchantIdentityDelegation',
		'subject'          => $host,
		'authorizedIssuer' => FIDEM_HOST,
		'issuedAt'         => fidem_ahora(),
		'expiresAt'        => fidem_ahora( FIDEM_MIDD_DIAS * DAY_IN_SECONDS ),
	);
	$firma           = sodium_crypto_sign_detached( fidem_jcs( $claims ), base64_decode( $k['sk'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- stored binary key
	$claims['proof'] = array(
		'type'               => 'MerchantIdentityProof-v1',
		'alg'                => 'Ed25519',
		'created'            => $claims['issuedAt'],
		'verificationMethod' => 'https://' . $host . '/.well-known/mia-keys.json#' . $k['kid'],
		'proofValue'         => fidem_b64u( $firma ),
	);
	$todos[ $host ] = wp_json_encode( $claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	update_option( 'fidem_midd', $todos, false );
	return $todos[ $host ];
}

/** The MIA kept for $host, if it is Fidem's, for this host and still valid. '' if not. */
function fidem_mia( $host ) {
	$todos = get_option( 'fidem_mia', array() );
	$texto = ( is_array( $todos ) && isset( $todos[ $host ] ) ) ? (string) $todos[ $host ] : '';
	$m     = json_decode( $texto, true );
	if ( ! is_array( $m ) || ! isset( $m['subject'], $m['expiresAt'], $m['issuer']['domain'], $m['proof'] ) ) {
		return '';
	}
	if ( $m['subject'] !== $host || FIDEM_HOST !== $m['issuer']['domain'] || $m['expiresAt'] <= fidem_ahora() ) {
		return '';
	}
	if ( $m['expiresAt'] <= fidem_ahora( 2 * DAY_IN_SECONDS ) && ! wp_next_scheduled( 'fidem_refresca' ) ) {
		wp_schedule_single_event( time(), 'fidem_refresca' );   // two days left: ask WP-Cron for a fresh one, without waiting
	}
	return $texto;
}

/** Downloads the MIA of this domain and of www (one per host: MIA compares the subject with the exact host). */
function fidem_baja_mia() {
	$d     = fidem_dominio();
	$todos = array();
	foreach ( array( $d, 'www.' . $d ) as $host ) {
		$r = wp_remote_get(
			'https://' . FIDEM_HOST . '/v/' . rawurlencode( $d ) . '/merchant-identity.json?subject=' . rawurlencode( $host ),
			array(
				'timeout'    => 5,
				'headers'    => array( 'Accept' => 'application/merchant-identity+json' ),
				'user-agent' => 'fidem-wordpress/' . FIDEM_VERSION,
			)
		);
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			continue;
		}
		$texto = (string) wp_remote_retrieve_body( $r );
		$m     = json_decode( $texto, true );
		if ( is_array( $m ) && isset( $m['subject'], $m['proof'] ) && $m['subject'] === $host && strlen( $texto ) < 65536 ) {
			$todos[ $host ] = $texto;
		}
	}
	return $todos;
}

/** Serves the three MIA paths. Returns what it served ('mia', 'midd', 'jwks') or ''. */
function fidem_responde_mia( $ruta, $salir = true ) {
	$rutas = array(
		'/.well-known/merchant-identity.json' => 'mia',
		'/.well-known/mia-delegation.json'    => 'midd',
		'/.well-known/mia-keys.json'          => 'jwks',
	);
	if ( ! isset( $rutas[ $ruta ] ) || get_option( 'fidem_enlazar', '1' ) !== '1' || '' === fidem_codigo() || '' === fidem_dominio() ) {
		return '';
	}
	$que  = $rutas[ $ruta ];
	$host = fidem_host();
	if ( 'mia' === $que ) {
		$cuerpo = fidem_mia( $host );
		if ( '' === $cuerpo ) {
			fidem_estado();   // 0.3.1: no copy yet or expired: if the saved status is old, ask WP-Cron for a refresh now
		}
		$tipo   = 'application/merchant-identity+json';
	} elseif ( 'midd' === $que ) {
		$cuerpo = fidem_midd( $host );
		$tipo   = 'application/merchant-delegation+json';
	} else {
		$k      = fidem_clave_tienda();
		$cuerpo = null === $k ? '' : wp_json_encode(
			array(
				'keys' => array(
					array(
						'kty' => 'OKP',
						'crv' => 'Ed25519',
						'use' => 'sig',
						'kid' => $k['kid'],
						'x'   => $k['pk'],
					),
				),
			)
		);
		$tipo   = 'application/jwk-set+json';
	}
	if ( '' === $cuerpo ) {
		return '';
	}
	if ( $salir ) {
		status_header( 200 );
		header( 'Content-Type: ' . $tipo );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'Access-Control-Allow-Origin: *' );
		echo $cuerpo; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON built and validated by this plugin
		exit;
	}
	return $que;
}

/*
 * Status of this shop at Fidem. A visitor's page never waits for Fidem: the page only reads the status saved in the database.
 * The status is refreshed in the background by WP-Cron, and also when an admin opens the dashboard (WP-Cron does not run on
 * some hostings). It comes from the light public endpoint https://fidemcheck.com/v/<domain> (JSON). A saved status older than
 * three days counts as unknown, so the seal disappears if the shop stops being verified and the refresh is failing.
 */
define( 'FIDEM_REFRESCO', HOUR_IN_SECONDS );
define( 'FIDEM_CADUCA', 3 * DAY_IN_SECONDS );

/** The saved status: array( 'estado' => 'verified' | other status | 'unknown', 't' => time of the last answer from Fidem ). */
function fidem_estado_guardado() {
	$g = get_option( 'fidem_estado', array() );
	return ( is_array( $g ) && isset( $g['estado'], $g['t'] ) ) ? $g : array( 'estado' => 'unknown', 't' => 0 );
}

/** Translates the answer of /v/<domain> (status: valid, in_review, domain_proven, expired, revoked, not_verified). */
function fidem_lee_respuesta( $codigo, $cuerpo ) {
	if ( 200 !== $codigo && 404 !== $codigo ) {
		return '';
	}
	$j = json_decode( (string) $cuerpo, true );
	if ( ! is_array( $j ) || ! isset( $j['status'] ) || ! is_string( $j['status'] ) ) {
		return '';
	}
	$s = preg_replace( '/[^a-z_]/', '', $j['status'] );
	return 'valid' === $s ? 'verified' : $s;
}

/** Asks Fidem and saves the answer. Only from WP-Cron, the dashboard or the settings page; never while a visitor's page is built. */
function fidem_refresca() {
	$d = fidem_dominio();
	if ( '' === $d ) {
		return 'unknown';
	}
	$r = wp_remote_get(
		'https://' . FIDEM_HOST . '/v/' . rawurlencode( $d ),
		array(
			'timeout'    => 5,
			'headers'    => array( 'Accept' => 'application/json' ),
			'user-agent' => 'fidem-wordpress/' . FIDEM_VERSION,
		)
	);
	$estado = is_wp_error( $r ) ? '' : fidem_lee_respuesta( (int) wp_remote_retrieve_response_code( $r ), wp_remote_retrieve_body( $r ) );
	if ( '' === $estado ) {   // Fidem did not answer: the last answer stays until it is three days old
		return fidem_estado();
	}
	update_option( 'fidem_estado', array( 'estado' => $estado, 't' => time() ), false );
	if ( 'verified' === $estado ) {
		$mia = fidem_baja_mia();
		if ( $mia ) {
			update_option( 'fidem_mia', $mia, false );
		}
	} else {
		delete_option( 'fidem_mia' );   // not verified any more: no assertion is served
	}
	return $estado;
}

add_action( 'fidem_refresca', 'fidem_refresca' );

add_action(
	'init',
	function () {   // hourly in the background, also when the seal is not shown: the MIA copy must stay fresh
		if ( '' !== fidem_codigo() && ! wp_next_scheduled( 'fidem_refresca_hora' ) ) {
			wp_schedule_event( time() + 60, 'hourly', 'fidem_refresca_hora' );
		}
	}
);
add_action( 'fidem_refresca_hora', 'fidem_refresca' );

/** The status to show. Reads the database only; if the saved one is old, asks WP-Cron for a refresh and returns at once. */
function fidem_estado( $forzar = false ) {
	if ( $forzar ) {
		return fidem_refresca();
	}
	$g    = fidem_estado_guardado();
	$edad = time() - (int) $g['t'];
	if ( $edad > FIDEM_REFRESCO && ! wp_next_scheduled( 'fidem_refresca' ) ) {
		wp_schedule_single_event( time(), 'fidem_refresca' );
	}
	return $edad <= FIDEM_CADUCA ? (string) $g['estado'] : 'unknown';
}

add_action(
	'admin_init',
	function () {   // fallback for hostings where WP-Cron does not run: an admin in the dashboard refreshes it
		if ( current_user_can( 'manage_options' ) && time() - (int) fidem_estado_guardado()['t'] > FIDEM_REFRESCO && ! get_transient( 'fidem_intento' ) ) {
			set_transient( 'fidem_intento', 1, 10 * MINUTE_IN_SECONDS );
			fidem_refresca();
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		wp_schedule_single_event( time(), 'fidem_refresca' );
	}
);

/** The seal, only while the shop is verified. */
function fidem_sello_html() {
	if ( 'verified' !== fidem_estado() ) {
		return '';
	}
	$d     = fidem_dominio();
	$url   = 'https://' . FIDEM_HOST . '/v/' . rawurlencode( $d );
	$texto = __( 'Verified by Fidem', 'fidem-verification' );
	// 0.3.2: the seal is drawn inside the page. Nothing is loaded from fidemcheck.com, so visitors' browsers never contact Fidem
	// and the seal never shows as a broken image. It links to the public page, which always says the status of the day.
	return '<a class="fidem-sello" href="' . esc_url( $url ) . '" rel="noopener" target="_blank">'
		. '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="45" viewBox="0 0 200 56" role="img" aria-label="' . esc_attr( $texto . ', ' . $d ) . '">'
		. '<rect width="200" height="56" rx="14" fill="#0E1433"/><circle cx="28" cy="28" r="15" fill="#9AABFF"/>'
		. '<circle cx="28" cy="28" r="9.5" fill="none" stroke="#0E1433" stroke-width="2"/>'
		. '<path d="M23.5 28.2l3.2 3.2 6-6.4" fill="none" stroke="#0E1433" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<text x="52" y="25" font-family="Arial,Helvetica,sans-serif" font-size="13" font-weight="700" fill="#FFFFFF">' . esc_html( $texto ) . '</text>'
		. '<text x="52" y="41" font-family="Arial,Helvetica,sans-serif" font-size="10.5" fill="#9AABFF">' . esc_html( substr( $d, 0, 26 ) ) . '</text></svg>'
		. '</a>';
}

add_shortcode( 'fidem_sello', 'fidem_sello_html' );

add_action(
	'wp_footer',
	function () {
		if ( get_option( 'fidem_sello_pie', '0' ) === '1' ) {
			echo '<div class="fidem-sello-pie" style="text-align:center;padding:16px 0">' . fidem_sello_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built with esc_url and esc_attr
		}
	}
);

// ------------------------------------------------------------------ settings page
add_action(
	'admin_menu',
	function () {
		$padre = class_exists( 'WooCommerce' ) ? 'woocommerce' : 'options-general.php';
		add_submenu_page( $padre, 'Fidem', 'Fidem', 'manage_options', 'fidem', 'fidem_pagina' );
	}
);

add_action(
	'admin_init',
	function () {
		register_setting( 'fidem', 'fidem_codigo', array( 'type' => 'string', 'sanitize_callback' => 'fidem_limpia_codigo', 'default' => '' ) );
		register_setting( 'fidem', 'fidem_enlazar', array( 'type' => 'string', 'sanitize_callback' => 'fidem_limpia_si_no', 'default' => '1' ) );
		register_setting( 'fidem', 'fidem_sello_pie', array( 'type' => 'string', 'sanitize_callback' => 'fidem_limpia_si_no', 'default' => '0' ) );
	}
);

function fidem_limpia_codigo( $v ) {
	$v = strtolower( trim( (string) $v ) );
	$v = preg_replace( '/^fidem-verifica(tion|cion)=/', '', $v );
	delete_option( 'fidem_estado' );
	delete_option( 'fidem_mia' );
	return preg_match( '/^fidem-[0-9a-f]{20}$/', $v ) ? $v : '';
}

function fidem_limpia_si_no( $v ) {
	return '1' === (string) $v ? '1' : '0';
}

/**
 * Free report «Can an AI agent buy in your shop?» (0.4.0). Only when an admin presses the button: sends the domain name,
 * nothing else. Fidem makes the report in the background; the plugin saves the answer and asks again on the next press.
 */
function fidem_informe_guardado() {
	$g = get_option( 'fidem_informe', array() );
	return is_array( $g ) ? $g : array();
}

function fidem_pide_informe() {
	$r = wp_remote_post(
		'https://' . FIDEM_HOST . '/api/v1/informe/plugin',
		array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json', 'User-Agent' => 'FidemWordPress/' . FIDEM_VERSION ),
			'body'    => wp_json_encode( array( 'dominio' => fidem_dominio() ) ),
		)
	);
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return array( 'estado' => 'error' );
	}
	$d = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	if ( ! is_array( $d ) || ! isset( $d['estado'] ) ) {
		return array( 'estado' => 'error' );
	}
	$limpio = array( 'estado' => 'listo' === $d['estado'] ? 'listo' : 'en_curso' );
	if ( 'listo' === $limpio['estado'] ) {
		$url = isset( $d['url'] ) ? (string) $d['url'] : '';
		if ( 0 !== strpos( (string) get_locale(), 'es' ) && isset( $d['url_en'] ) ) {   // the full report in English when the dashboard is not in Spanish
			$url = (string) $d['url_en'];
		}
		$limpio['url']       = 0 === strpos( $url, 'https://' . FIDEM_HOST . '/informe/' ) ? $url : '';
		$limpio['hecho']     = isset( $d['hecho'] ) ? substr( (string) $d['hecho'], 0, 10 ) : '';
		$limpio['preguntas'] = array();
		foreach ( (array) ( isset( $d['preguntas'] ) ? $d['preguntas'] : array() ) as $q ) {
			if ( is_array( $q ) && isset( $q['clave'], $q['estado'] ) ) {
				$limpio['preguntas'][ sanitize_key( $q['clave'] ) ] = sanitize_key( $q['estado'] );
			}
		}
	}
	update_option( 'fidem_informe', $limpio, false );
	return $limpio;
}

function fidem_informe_html( $inf ) {
	$titulos = array(
		'entrar'      => __( 'Can agents get in?', 'fidem-verification' ),
		'producto'    => __( 'Does it understand what you sell and at what price?', 'fidem-verification' ),
		'quien'       => __( 'Does it know who you are?', 'fidem-verification' ),
		'condiciones' => __( 'Does it find your terms?', 'fidem-verification' ),
		'pago'        => __( 'Is it ready to pay with agents?', 'fidem-verification' ),
	);
	$estados = array(
		'bien'     => __( 'Good', 'fidem-verification' ),
		'mejorar'  => __( 'To improve', 'fidem-verification' ),
		'falla'    => __( 'Fails', 'fidem-verification' ),
		'sin_dato' => __( 'No data', 'fidem-verification' ),
	);
	$h = '';
	if ( isset( $inf['estado'] ) && 'listo' === $inf['estado'] && ! empty( $inf['preguntas'] ) ) {
		$h .= '<table class="widefat striped" style="max-width:640px"><tbody>';
		foreach ( $titulos as $clave => $titulo ) {
			$e  = isset( $inf['preguntas'][ $clave ] ) ? $inf['preguntas'][ $clave ] : 'sin_dato';
			$h .= '<tr><td>' . esc_html( $titulo ) . '</td><td><strong>' . esc_html( isset( $estados[ $e ] ) ? $estados[ $e ] : $estados['sin_dato'] ) . '</strong></td></tr>';
		}
		$h .= '</tbody></table>';
		if ( ! empty( $inf['url'] ) ) {
			$h .= '<p><a href="' . esc_url( $inf['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'See the full report, with what to fix in each point', 'fidem-verification' ) . '</a></p>';
		}
	} elseif ( isset( $inf['estado'] ) && 'en_curso' === $inf['estado'] ) {
		$h .= '<p>' . esc_html__( 'Fidem is looking at your shop. It takes about a minute: press the button again.', 'fidem-verification' ) . '</p>';
	} elseif ( isset( $inf['estado'] ) && 'error' === $inf['estado'] ) {
		$h .= '<p>' . esc_html__( 'Fidem could not be reached just now. Try again in a few minutes.', 'fidem-verification' ) . '</p>';
	}
	return $h;
}

function fidem_pagina() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$d      = fidem_dominio();
	$codigo = fidem_codigo();
	$estado = fidem_estado( ( isset( $_GET['fidem_mirar'] ) && check_admin_referer( 'fidem_mirar' ) ) || 0 === (int) fidem_estado_guardado()['t'] ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by check_admin_referer
	$textos = array(
		'verified'          => __( 'Your shop is verified by Fidem. The seal is showing where you enabled it.', 'fidem-verification' ),
		'in_review'         => __( 'Fidem has checked your domain and is reviewing your company. Nothing else to do here.', 'fidem-verification' ),
		'domain_proven'     => __( 'Your domain is proven on the Free plan. To get the signed file and the seal, switch to Verified in your Fidem account page.', 'fidem-verification' ),
		'not_verified'      => __( 'Not verified yet. Paste your code below, save, and press «Check» in your Fidem account page.', 'fidem-verification' ),
		'revoked'           => __( 'Fidem has revoked this verification. Check your email or write to hola@fidemcheck.com.', 'fidem-verification' ),
		'expired'           => __( 'The verification has expired. Fidem renews it every week; if it does not come back, check your account page.', 'fidem-verification' ),
		'unknown'           => __( 'Fidem could not be reached just now. Try again in a few minutes.', 'fidem-verification' ),
	);
	$texto  = isset( $textos[ $estado ] ) ? $textos[ $estado ] : $textos['not_verified'];
	$inf    = ( isset( $_GET['fidem_informe'] ) && check_admin_referer( 'fidem_informe' ) ) ? fidem_pide_informe() : fidem_informe_guardado(); // phpcs:ignore WordPress.Security.NonceVerification -- checked by check_admin_referer
	?>
	<div class="wrap">
		<h1>Fidem</h1>
		<p><?php echo esc_html( sprintf( /* translators: %s: domain */ __( 'Verification of %s for AI agents.', 'fidem-verification' ), $d ) ); ?></p>
		<div class="notice notice-<?php echo 'verified' === $estado ? 'success' : 'info'; ?> inline"><p><?php echo esc_html( $texto ); ?></p></div>
		<p><a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'fidem_mirar', '1' ), 'fidem_mirar' ) ); ?>"><?php esc_html_e( 'Check status now', 'fidem-verification' ); ?></a></p>
		<h2><?php esc_html_e( 'Can an AI agent buy in your shop?', 'fidem-verification' ); ?></h2>
		<p><?php esc_html_e( 'A free report on five questions: whether agents can get in, read your products and prices, know who you are, find your terms and pay. Fidem looks at your public pages only.', 'fidem-verification' ); ?></p>
		<?php echo fidem_informe_html( $inf ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?>
		<p><a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'fidem_informe', '1' ), 'fidem_informe' ) ); ?>"><?php echo esc_html( empty( $inf ) ? __( 'Look at my shop', 'fidem-verification' ) : __( 'Look again', 'fidem-verification' ) ); ?></a></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'fidem' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="fidem_codigo"><?php esc_html_e( 'Sign-up code', 'fidem-verification' ); ?></label></th>
					<td>
						<input name="fidem_codigo" id="fidem_codigo" type="text" class="regular-text code" value="<?php echo esc_attr( $codigo ); ?>" placeholder="fidem-0123456789abcdef0123" autocomplete="off" spellcheck="false">
						<p class="description"><?php esc_html_e( 'It is in the email Fidem sent you and in your account page. You can paste the whole line (fidem-verification=...).', 'fidem-verification' ); ?></p>
						<?php if ( '' !== $codigo ) : ?>
							<p class="description"><?php echo esc_html( sprintf( /* translators: %s: URL */ __( 'Fidem will find it at %s', 'fidem-verification' ), home_url( '/.well-known/fidem-verification.txt' ) ) ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Signed file', 'fidem-verification' ); ?></th>
					<td><label><input name="fidem_enlazar" type="checkbox" value="1" <?php checked( get_option( 'fidem_enlazar', '1' ), '1' ); ?>> <?php esc_html_e( 'Publish your signed identity on your domain, so AI agents find it: /.well-known/merchant-verification.json (linked to Fidem) and /.well-known/merchant-identity.json (IETF format, served from your site).', 'fidem-verification' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Seal', 'fidem-verification' ); ?></th>
					<td>
						<label><input name="fidem_sello_pie" type="checkbox" value="1" <?php checked( get_option( 'fidem_sello_pie', '0' ), '1' ); ?>> <?php esc_html_e( 'Show the Fidem seal in the footer while the shop is verified.', 'fidem-verification' ); ?></label>
						<p class="description"><?php esc_html_e( 'Or put the shortcode [fidem_sello] where you want it.', 'fidem-verification' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

register_uninstall_hook( __FILE__, 'fidem_desinstala' );

function fidem_desinstala() {
	delete_option( 'fidem_codigo' );
	delete_option( 'fidem_enlazar' );
	delete_option( 'fidem_sello_pie' );
	delete_option( 'fidem_estado' );
	delete_option( 'fidem_mia' );
	delete_option( 'fidem_midd' );
	delete_option( 'fidem_clave' );
	delete_option( 'fidem_informe' );
	delete_transient( 'fidem_estado' );   // versión 0.1.0
	delete_transient( 'fidem_intento' );
	wp_clear_scheduled_hook( 'fidem_refresca' );
	wp_clear_scheduled_hook( 'fidem_refresca_hora' );
}
