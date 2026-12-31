<?php
require_once __DIR__ . '/bootstrap.php';
define( 'PKWY_MUX_BASENAME', 'pkwy-mux/pkwy-mux.php' );
define( 'PKWY_MUX_SLUG', 'pkwy-mux' );
define( 'PKWY_MUX_UPDATE_REPO', 'pkwydigital/pkwy-mux' );
require_once __DIR__ . '/../includes/updater.php';

// --- deciding whether a release is newer -------------------------------
pkwy_mux_assert( 'newer release wins',        pkwy_mux_update_is_newer( '1.0.0', '1.0.1' ), true );
pkwy_mux_assert( 'same version does not',     pkwy_mux_update_is_newer( '1.0.1', '1.0.1' ), false );
pkwy_mux_assert( 'older release does not',    pkwy_mux_update_is_newer( '1.1.0', '1.0.9' ), false );
pkwy_mux_assert( 'v prefix tolerated',        pkwy_mux_update_is_newer( '1.0.0', 'v1.0.1' ), true );
pkwy_mux_assert( 'whitespace tolerated',      pkwy_mux_update_is_newer( '1.0.0', ' 1.0.1 ' ), true );
pkwy_mux_assert( 'empty tag is not newer',    pkwy_mux_update_is_newer( '1.0.0', '' ), false );
pkwy_mux_assert( 'rubbish tag is not newer',  pkwy_mux_update_is_newer( '1.0.0', 'latest' ), false );
pkwy_mux_assert( 'prerelease is not newer',   pkwy_mux_update_is_newer( '1.0.0', '1.0.1-beta1' ), false );

// --- which release asset to download -----------------------------------
// Only the exact built zip under this repository's releases :
// the first ".zip" by name could be anything attached, and the zipball carries
// tests/ and .github/ and unpacks to the wrong folder.
$ours = 'https://github.com/pkwydigital/pkwy-mux/releases/download/v1.2.0/pkwy-mux.zip';
$release = array(
	'tag_name' => 'v1.2.0',
	'zipball_url' => 'https://api.github.com/repos/pkwydigital/pkwy-mux/zipball/v1.2.0',
	'assets' => array(
		array( 'name' => 'aaa-other.zip', 'browser_download_url' => 'https://github.com/pkwydigital/pkwy-mux/releases/download/v1.2.0/aaa-other.zip' ),
		array( 'name' => 'notes.txt', 'browser_download_url' => 'https://example.com/notes.txt' ),
		array( 'name' => 'pkwy-mux.zip', 'browser_download_url' => $ours ),
	),
);
pkwy_mux_assert( 'the exact built zip is chosen over another zip', pkwy_mux_update_package_url( $release ), $ours );
pkwy_mux_assert( 'no zipball fallback',
	pkwy_mux_update_package_url( array( 'tag_name' => 'v1.2.0', 'zipball_url' => 'https://api.github.com/repos/pkwydigital/pkwy-mux/zipball/v1.2.0' ) ),
	'' );
pkwy_mux_assert( 'a pkwy-mux.zip hosted elsewhere is refused',
	pkwy_mux_update_package_url( array( 'assets' => array( array( 'name' => 'pkwy-mux.zip', 'browser_download_url' => 'https://example.com/pkwy-mux.zip' ) ) ) ),
	'' );
pkwy_mux_assert( 'nothing usable returns empty', pkwy_mux_update_package_url( array( 'tag_name' => 'v1.2.0' ) ), '' );

// --- is a package ours ----------------------------------------------------
pkwy_mux_assert( 'ours: release download', pkwy_mux_update_package_is_ours( $ours ), true );
pkwy_mux_assert( 'ours: other repo refused', pkwy_mux_update_package_is_ours( 'https://github.com/someone/pkwy-mux/releases/download/v9/pkwy-mux.zip' ), false );
pkwy_mux_assert( 'ours: wordpress.org refused', pkwy_mux_update_package_is_ours( 'https://downloads.wordpress.org/plugin/pkwy-mux.9.0.zip' ), false );
pkwy_mux_assert( 'ours: lookalike host refused', pkwy_mux_update_package_is_ours( 'https://github.com/pkwydigital/pkwy-mux.evil.example/x.zip' ), false );
pkwy_mux_assert( 'ours: http refused', pkwy_mux_update_package_is_ours( 'http://github.com/pkwydigital/pkwy-mux/releases/download/v1/pkwy-mux.zip' ), false );

// --- forced auto-update only for our own package --------------------------
// A wordpress.org plugin with the same slug would otherwise be auto-installed
// on every site .
$item_ours  = (object) array( 'plugin' => PKWY_MUX_BASENAME, 'package' => $ours );
$item_other = (object) array( 'plugin' => PKWY_MUX_BASENAME, 'package' => 'https://downloads.wordpress.org/plugin/pkwy-mux.9.0.zip' );
pkwy_mux_assert( 'auto: our package is forced on', pkwy_mux_update_force_auto( null, $item_ours ), true );
pkwy_mux_assert( 'auto: a foreign package keeps the site default', pkwy_mux_update_force_auto( null, $item_other ), null );
pkwy_mux_assert( 'auto: another plugin untouched', pkwy_mux_update_force_auto( false, (object) array( 'plugin' => 'x/x.php', 'package' => $ours ) ), false );

// --- the unpacked package must be this plugin at the offered version -------
// A zip with the wrong root would make WordPress delete pkwy-mux/ on every
// site, updater included, with no way back .
$tmp = sys_get_temp_dir() . '/pkwyc-src-' . getmypid();
@mkdir( $tmp . '/pkwy-mux', 0777, true );
file_put_contents( $tmp . '/pkwy-mux/pkwy-mux.php', "<?php\n/**\n * Plugin Name: PKWY MUX\n * Version:     1.4.0\n */\n" );
pkwy_mux_assert( 'source: right plugin and version passes', pkwy_mux_update_source_problem( $tmp . '/pkwy-mux/', '1.4.0' ), '' );
pkwy_mux_assert( 'source: version mismatch refused', pkwy_mux_update_source_problem( $tmp . '/pkwy-mux/', '1.5.0' ) !== '', true );
pkwy_mux_assert( 'source: wrong root refused', pkwy_mux_update_source_problem( $tmp . '/', '1.4.0' ) !== '', true );
@mkdir( $tmp . '/other', 0777, true );
file_put_contents( $tmp . '/other/pkwy-mux.php', "<?php\n/**\n * Plugin Name: Something Else\n * Version:     1.4.0\n */\n" );
pkwy_mux_assert( 'source: another plugin refused', pkwy_mux_update_source_problem( $tmp . '/other/', '1.4.0' ) !== '', true );
pkwy_mux_assert( 'source: unknown expected version checks identity only', pkwy_mux_update_source_problem( $tmp . '/pkwy-mux/', '' ), '' );

// --- "Check again" on Dashboard, Updates refetches the release -------------
pkwy_mux_assert( 'refetch on force-check', pkwy_mux_update_should_refetch( array( 'force-check' => '1' ) ), true );
pkwy_mux_assert( 'no refetch otherwise', pkwy_mux_update_should_refetch( array() ), false );

// --- the header names where updates come from ------------------------------
$head = file_get_contents( __DIR__ . '/../pkwy-mux.php' );
pkwy_mux_assert( 'header: Update URI points at the repo', (bool) preg_match( '/^ \* Update URI:\s+https:\/\/github\.com\/pkwydigital\/pkwy-mux\s*$/m', $head ), true );

// --- signed releases -------------------------------------------
// Every update must carry pkwy-mux.zip.sig, an Ed25519 signature made
// with a key that lives only in Parkway's Keychain. Taking over the GitHub
// account is then not enough to push code to every site.
pkwy_mux_assert( 'two trusted keys, primary and backup', pkwy_mux_update_signing_keys(), array(
	'e1G3U8IYzVHNIehv0Pf5wiRG71L9vHUBsNz6+EItau0=',
	'UUhwVQSV+s+VooTc3+jsBn1E1MnEAOgTCeu6GMUwLAk=',
) );
pkwy_mux_assert( 'signature sits beside our package', pkwy_mux_update_signature_url( $ours ), $ours . '.sig' );
pkwy_mux_assert( 'no signature url for a foreign package', pkwy_mux_update_signature_url( 'https://example.com/pkwy-mux.zip' ), '' );

$k1   = sodium_crypto_sign_keypair();
$k2   = sodium_crypto_sign_keypair();
$k3   = sodium_crypto_sign_keypair();
$keys = array( base64_encode( sodium_crypto_sign_publickey( $k1 ) ), base64_encode( sodium_crypto_sign_publickey( $k2 ) ) );
$zip  = $tmp . '/signed.zip';
file_put_contents( $zip, 'PK pretend zip bytes ' . str_repeat( 'x', 500 ) );
$sig1 = base64_encode( sodium_crypto_sign_detached( file_get_contents( $zip ), sodium_crypto_sign_secretkey( $k1 ) ) );
$sig2 = base64_encode( sodium_crypto_sign_detached( file_get_contents( $zip ), sodium_crypto_sign_secretkey( $k2 ) ) );
$sig3 = base64_encode( sodium_crypto_sign_detached( file_get_contents( $zip ), sodium_crypto_sign_secretkey( $k3 ) ) );
pkwy_mux_assert( 'signed with the primary key: accepted', pkwy_mux_update_signature_problem( $zip, $sig1 . "\n", $keys ), '' );
pkwy_mux_assert( 'signed with the backup key: accepted', pkwy_mux_update_signature_problem( $zip, $sig2, $keys ), '' );
pkwy_mux_assert( 'signed with another key: refused', pkwy_mux_update_signature_problem( $zip, $sig3, $keys ) !== '', true );
pkwy_mux_assert( 'no signature: refused', pkwy_mux_update_signature_problem( $zip, '', $keys ) !== '', true );
pkwy_mux_assert( 'malformed signature: refused', pkwy_mux_update_signature_problem( $zip, 'not base64 !!', $keys ) !== '', true );
pkwy_mux_assert( 'short signature: refused', pkwy_mux_update_signature_problem( $zip, base64_encode( 'short' ), $keys ) !== '', true );
pkwy_mux_assert( 'no trusted keys: refused', pkwy_mux_update_signature_problem( $zip, $sig1, array() ) !== '', true );
pkwy_mux_assert( 'malformed trusted key is skipped, good one still works', pkwy_mux_update_signature_problem( $zip, $sig2, array( 'junk', $keys[1] ) ), '' );
pkwy_mux_assert( 'missing zip: refused', pkwy_mux_update_signature_problem( $tmp . '/nope.zip', $sig1, $keys ) !== '', true );
file_put_contents( $zip, 'tampered', FILE_APPEND );
pkwy_mux_assert( 'tampered zip: refused', pkwy_mux_update_signature_problem( $zip, $sig1, $keys ) !== '', true );

pkwy_mux_results();
