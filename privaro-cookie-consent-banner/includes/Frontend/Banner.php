<?php
/**
 * Frontend Banner class.
 *
 * @package WPEU\CookieSuite
 */

declare(strict_types=1);

namespace WPEU\CookieSuite\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPEU\CookieSuite\Consent\Categories;
use WPEU\CookieSuite\Consent\BannerTexts;
use WPEU\CookieSuite\Settings\SettingsRepository;

/**
 * Handles the cookie consent banner on the frontend.
 */
final class Banner {

	/**
	 * Whether the current request is an admin Live Preview render.
	 *
	 * Prefer this over the WPEU_CS_PREVIEW constant so PHPUnit can reset state.
	 *
	 * @var bool
	 */
	private static bool $preview_mode = false;

	/**
	 * Enable or disable preview mode for this request.
	 *
	 * @param bool $enabled Preview flag.
	 */
	public static function set_preview_mode( bool $enabled ): void {
		self::$preview_mode = $enabled;
	}

	/**
	 * Whether banner assets should render in Live Preview mode.
	 */
	public static function is_preview_mode(): bool {
		return self::$preview_mode;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'attach_inline_assets' ), 100 );
	}

	/**
	 * Enqueue assets.
	 */
	public function enqueue_assets(): void {
		if ( ( is_admin() && ! self::is_preview_mode() ) || is_login() ) {
			return;
		}

		$script_path = WPEU_CS_PATH . 'assets/js/cookieconsent.bundle.js';
		$style_path  = WPEU_CS_PATH . 'assets/css/cookieconsent.bundle.css';

		if ( ! is_readable( $script_path ) || ! is_readable( $style_path ) ) {
			return;
		}

		wp_enqueue_style(
			'wpeu-cs-cookieconsent',
			WPEU_CS_URL . 'assets/css/cookieconsent.bundle.css',
			array(),
			WPEU_CS_VERSION
		);

		wp_enqueue_style(
			'wpeu-cs-frontend',
			WPEU_CS_URL . 'assets/css/frontend.css',
			array(),
			WPEU_CS_VERSION
		);

		wp_enqueue_script(
			'wpeu-cs-cookieconsent',
			WPEU_CS_URL . 'assets/js/cookieconsent.bundle.js',
			array(),
			WPEU_CS_VERSION,
			true
		);
	}

	/**
	 * Attach inline banner styles and CookieConsent bootstrap via wp_enqueue API.
	 */
	public function attach_inline_assets(): void {
		if ( ( is_admin() && ! self::is_preview_mode() ) || is_login() ) {
			return;
		}

		if ( ! wp_script_is( 'wpeu-cs-cookieconsent', 'enqueued' ) ) {
			return;
		}

		$config        = $this->get_config();
		$settings      = SettingsRepository::instance()->get_effective_settings();
		$banner_ui     = $settings['banner_ui'] ?? array();
		$theme         = $banner_ui['theme'] ?? 'light';
		$primary       = sanitize_hex_color( $banner_ui['primary_color'] ?? '' ) ?: '#30363c';
		$is_preview    = self::is_preview_mode();
		$cookie_secure = is_ssl() && ! $is_preview;
		$wp_consent_map   = Categories::get_wp_consent_map();
		$locale           = BannerTexts::get_active_locale();
		$reload_on_revoke = ! empty( $settings['reload_on_revoke'] );
		$consent_revision = max( 0, (int) ( $settings['consent_revision'] ?? 0 ) );
		$cookie_path_js   = wp_json_encode( COOKIEPATH );
		$cookie_domain_js = wp_json_encode( COOKIE_DOMAIN );

		wp_add_inline_style(
			'wpeu-cs-frontend',
			':root {'
			. '--cc-btn-primary-bg:' . esc_html( $primary ) . ';'
			. '--cc-btn-primary-border-color:' . esc_html( $primary ) . ';'
			. '--cc-toggle-on-bg:' . esc_html( $primary ) . ';'
			. '--cc-link-color:' . esc_html( $primary ) . ';'
			. '}'
		);

		if ( 'dark' === $theme ) {
			wp_add_inline_script(
				'wpeu-cs-cookieconsent',
				"document.documentElement.classList.add('cc--darkmode');",
				'before'
			);
		}

		$logging_enabled = ! array_key_exists( 'consent_logging_enabled', $settings ) || ! empty( $settings['consent_logging_enabled'] );
		$log_nonce       = $logging_enabled && ! $is_preview ? wp_create_nonce( 'wpeu-cs-log' ) : null;

		$secure_js     = $cookie_secure ? "'; Secure'" : "''";
		$is_preview_js = $is_preview ? 'true' : 'false';
		$reload_js     = $reload_on_revoke ? 'true' : 'false';

		$script = '(function(){window.addEventListener("load",function(){'
			. 'const cookiePath=' . $cookie_path_js . ';'
			. 'const cookieDomain=' . $cookie_domain_js . ';'
			. 'const cookieDomainAttr=cookieDomain?"; domain="+cookieDomain:"";'
			. 'const cookieMaxAge=function(maxAge,secureAttr){'
			. 'return "; path="+cookiePath+"; max-age="+maxAge+"; SameSite=Lax"+secureAttr+cookieDomainAttr;};'
			. 'const cc=window.CookieConsent;if(!cc||typeof cc.run!=="function"){return;}'
			. 'const isPreview=' . $is_preview_js . ';'
			. 'if(!isPreview&&typeof window.wp_set_consent!=="function"){'
			. 'window.wp_set_consent=function(category,status){'
			. 'document.dispatchEvent(new CustomEvent("wp_api_set_consent",{detail:{category:category,status:status}}));'
			. '};}'
			. 'if(isPreview&&typeof cc.reset==="function"){cc.reset(true);}'
			. 'const logNonce=' . wp_json_encode( $log_nonce ) . ';'
			. 'const uuidCookie=document.cookie.match(/(?:^|; *)wpeu_consent_uuid=([^;]*)/);'
			. 'if(!isPreview&&!logNonce&&uuidCookie){document.cookie="wpeu_consent_uuid="+cookieMaxAge(0,' . $secure_js . ');}'
			. 'const generateWpeuUuid=function(){return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g,function(c){'
			. 'const r=Math.random()*16|0,v=c==="x"?r:(r&0x3|0x8);return v.toString(16);});};'
			. 'let wpeuUuid=uuidCookie?uuidCookie[1]:"";'
			. 'const ensureWpeuUuid=function(){if(wpeuUuid){return wpeuUuid;}'
			. 'wpeuUuid=generateWpeuUuid();document.cookie="wpeu_consent_uuid="+wpeuUuid+cookieMaxAge(34128000,' . $secure_js . ');'
			. 'return wpeuUuid;};'
			. 'const logConsentEvent=function(eventType,categories){if(!logNonce){return;}'
			. 'const data=new FormData();data.append("action","wpeu_cs_log_consent");'
			. 'data.append("nonce",logNonce);'
			. 'data.append("event_type",eventType);data.append("consent_uuid",ensureWpeuUuid());'
			. 'data.append("page_url",window.location.href);'
			. 'data.append("locale",' . wp_json_encode( $locale ) . ');'
			. 'if(categories){Object.keys(categories).forEach(function(cat){data.append("categories["+cat+"]",categories[cat]?1:0);});}'
			. 'fetch(' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',{method:"POST",body:data,keepalive:true}).catch(function(err){console.error("WPEU Log Error:",err);});};'
			. 'const syncWpeuCookies=function(){'
			. 'if(typeof cc.getConfig!=="function"||typeof cc.acceptedCategory!=="function"){return {};}'
			. 'const consentIsValid=typeof cc.validConsent!=="function"||cc.validConsent();'
			. 'if(!consentIsValid){return {};}'
			. 'const categories=Object.keys(cc.getConfig().categories);const consentData={};'
			. 'const mapping=' . wp_json_encode( $wp_consent_map ) . ';'
			. 'const secureAttr=' . $secure_js . ';const wpConsentState={};'
			. 'Object.keys(mapping).forEach(function(slug){const wpCat=mapping[slug];'
			. 'if(wpCat&&typeof wpConsentState[wpCat]==="undefined"){wpConsentState[wpCat]=false;}});'
			. 'const consentRevision=' . (int) $consent_revision . ';'
			. 'categories.forEach(function(cat){const accepted=!!cc.acceptedCategory(cat);consentData[cat]=accepted;'
			. 'document.cookie="wpeu_"+cat+"="+(accepted?"1":"0")+cookieMaxAge(31536000,secureAttr);'
			. 'const wpCat=mapping[cat];if(wpCat&&accepted){wpConsentState[wpCat]=true;}});'
			. 'Object.keys(wpConsentState).forEach(function(wpCat){window.wp_set_consent(wpCat,wpConsentState[wpCat]?"allow":"deny");});'
			. 'document.cookie="wpeu_consent="+encodeURIComponent(JSON.stringify(consentData))+cookieMaxAge(31536000,secureAttr);'
			. 'document.cookie="wpeu_consent_rev="+String(consentRevision)+cookieMaxAge(31536000,secureAttr);'
			. 'document.dispatchEvent(new CustomEvent("wpeu-consent-updated",{detail:consentData}));return consentData;};'
			. 'const logConsentFromState=function(consentData){const categories=Object.keys(cc.getConfig().categories);'
			. 'let eventType="save_preferences";const allEnabled=categories.filter(function(c){return !cc.getConfig().categories[c].readOnly;});'
			. 'const acceptedEnabled=allEnabled.filter(function(c){return consentData[c];});'
			. 'if(acceptedEnabled.length===allEnabled.length){eventType="accept_all";}'
			. 'else if(acceptedEnabled.length===0){eventType="reject_all";}'
			. 'logConsentEvent(eventType,consentData);};'
			. 'const ccConfig=' . wp_json_encode( $config ) . ';'
			. 'ccConfig.onConsent=function(){syncWpeuCookies();};'
			. 'ccConfig.onFirstConsent=function(){const consentData=syncWpeuCookies();logConsentFromState(consentData);};'
			. 'ccConfig.onChange=function(event){const consentData=syncWpeuCookies();'
			. 'if(event&&event.changedCategories&&event.changedCategories.length>0){logConsentFromState(consentData);}};'
			. 'if(!isPreview){document.querySelectorAll(\'a[href="#wpeu-manage-consent"]\').forEach(function(link){'
			. 'link.setAttribute("data-cc","show-preferencesModal");});}'
			. 'cc.run(ccConfig);'
			. 'if(isPreview&&typeof cc.show==="function"){cc.show(true);return;}'
			. 'window.addEventListener("wpeu-cs-revoke",function(){const secureAttr=' . $secure_js . ';'
			. 'const categories=Object.keys(cc.getConfig().categories);logConsentEvent("revoke",{});'
			. 'const revokeAttrs="; path="+cookiePath+"; expires=Thu, 01 Jan 1970 00:00:00 GMT; SameSite=Lax"+secureAttr+cookieDomainAttr;'
			. 'const deniedDetail={};const mapping=' . wp_json_encode( $wp_consent_map ) . ';'
			. 'const wpConsentState={};'
			. 'Object.keys(mapping).forEach(function(slug){const wpCat=mapping[slug];if(wpCat){wpConsentState[wpCat]=false;}});'
			. 'categories.forEach(function(cat){deniedDetail[cat]=false;document.cookie="wpeu_"+cat+"="+revokeAttrs;});'
			. 'document.cookie="wpeu_consent="+revokeAttrs;'
			. 'document.cookie="wpeu_consent_rev="+revokeAttrs;'
			. 'document.cookie="wpeu_consent_uuid="+revokeAttrs;'
			. 'Object.keys(wpConsentState).forEach(function(wpCat){if(typeof window.wp_set_consent==="function"){window.wp_set_consent(wpCat,"deny");}});'
			. 'cc.reset(true);wpeuUuid="";'
			. 'document.dispatchEvent(new CustomEvent("wpeu-consent-updated",{detail:deniedDetail}));'
			. 'document.dispatchEvent(new CustomEvent("wpeu-consent-revoked"));'
			. 'if(' . $reload_js . '){window.location.reload();}else{cc.run(ccConfig);if(typeof cc.show==="function"){cc.show(true);}}});'
			. '});})();';

		wp_add_inline_script( 'wpeu-cs-cookieconsent', $script, 'after' );
	}

	/**
	 * Legacy hook for inline banner config (deprecated).
	 *
	 * @deprecated Use attach_inline_assets().
	 */
	public function render_config(): void {
		$this->attach_inline_assets();
	}

	/**
	 * Build CookieConsent config array.
	 *
	 * @return array<string, mixed>
	 */
	private function get_config(): array {
		$settings        = SettingsRepository::instance()->get_effective_settings();
		$all_categories  = Categories::get_enabled_for_banner();
		$eu_mode         = ! isset( $settings['eu_mode'] ) || ! empty( $settings['eu_mode'] );
		$show_reject_all = ! empty( $settings['show_reject_all'] );
		// ePrivacy: refuse must be as easy as accept while in EU opt-in mode.
		if ( $eu_mode ) {
			$show_reject_all = true;
		}
		$banner_ui  = is_array( $settings['banner_ui'] ?? null ) ? $settings['banner_ui'] : array();
		$layout_raw = (string) ( $banner_ui['layout'] ?? 'box' );
		$layout     = in_array( $layout_raw, array( 'box', 'bar' ), true ) ? $layout_raw : 'box';
		$position   = self::map_consent_modal_position( (string) ( $banner_ui['position'] ?? 'bottom-right' ) );

		$locale = BannerTexts::get_active_locale();

		$categories_config = array();
		foreach ( $all_categories as $id => $category ) {
			$read_only = ! empty( $category['read_only'] );
			// Opt-out: optional categories start enabled; opt-in (EU): disabled until consent.
			$enabled = $read_only ? true : ( $eu_mode ? false : true );
			$categories_config[ $id ] = array(
				'readOnly' => $read_only,
				'enabled'  => $enabled,
			);
		}

		// Ship every configured locale so CookieConsent can match <html lang="ru-RU"> → ru.
		$translations = array();
		foreach ( array_keys( BannerTexts::get_locales() ) as $lang_code ) {
			$texts      = BannerTexts::get_strings( $lang_code );
			$policy_urls = BannerTexts::resolve_policy_urls( $lang_code, $settings );
			$translations[ $lang_code ] = $this->build_cc_translation(
				$texts,
				$all_categories,
				$show_reject_all,
				$this->build_footer_html(
					$policy_urls['privacy_policy_url'],
					$policy_urls['cookie_policy_url'],
					$texts
				)
			);
		}
		if ( ! isset( $translations[ $locale ] ) ) {
			$texts       = BannerTexts::get_strings( $locale );
			$policy_urls = BannerTexts::resolve_policy_urls( $locale, $settings );
			$translations[ $locale ] = $this->build_cc_translation(
				$texts,
				$all_categories,
				$show_reject_all,
				$this->build_footer_html(
					$policy_urls['privacy_policy_url'],
					$policy_urls['cookie_policy_url'],
					$texts
				)
			);
		}

		$language = array(
			'default'      => $locale,
			'translations' => $translations,
		);

		// Document lang (e.g. ru-RU) wins over PHP site locale when translations exist.
		// Preview forces locale via filter — skip autoDetect so admin tab language is shown.
		if ( ! self::is_preview_mode() ) {
			$language['autoDetect'] = 'document';
		}

		$cc_cookie = array(
			'name'             => 'wpeu_cc',
			'path'             => COOKIEPATH,
			'expiresAfterDays' => 365,
			'sameSite'         => 'Lax',
			'secure'           => is_ssl(),
		);
		if ( COOKIE_DOMAIN ) {
			$cc_cookie['domain'] = COOKIE_DOMAIN;
		}

		$config = array(
			'revision'         => max( 0, (int) ( $settings['consent_revision'] ?? 0 ) ),
			'mode'             => $eu_mode ? 'opt-in' : 'opt-out',
			'manageScriptTags' => false,
			'autoClearCookies' => false,
			'cookie'           => $cc_cookie,
			'guiOptions'       => array(
				'consentModal' => array(
					'layout'             => $layout,
					'position'           => $position,
					'flipButtons'        => false,
					'equalWeightButtons' => true,
				),
				'preferencesModal' => array(
					'layout'             => 'box',
					'position'           => 'right',
					'flipButtons'        => false,
					'equalWeightButtons' => true,
				),
			),
			'categories' => $categories_config,
			'language'   => $language,
		);

		if ( self::is_preview_mode() ) {
			$config['autoShow']                   = false;
			$config['cookie']['name']             = 'wpeu_cs_preview_cc';
			$config['cookie']['expiresAfterDays'] = 1;
		}

		return $config;
	}

	/**
	 * Build consent modal footer links using per-locale labels.
	 *
	 * @param string               $privacy_url Privacy policy URL.
	 * @param string               $cookie_url  Cookie policy URL.
	 * @param array<string,string> $texts       Locale banner strings.
	 */
	private function build_footer_html( string $privacy_url, string $cookie_url, array $texts ): string {
		$footer_links = array();
		if ( '' !== $privacy_url ) {
			$label = (string) ( $texts['privacy_policy_link'] ?? 'Privacy Policy' );
			$footer_links[] = '<a href="' . esc_url( $privacy_url ) . '">' . esc_html( $label ) . '</a>';
		}
		if ( '' !== $cookie_url ) {
			$label = (string) ( $texts['cookie_policy_link'] ?? 'Cookie Policy' );
			$footer_links[] = '<a href="' . esc_url( $cookie_url ) . '">' . esc_html( $label ) . '</a>';
		}

		return implode( ' | ', $footer_links );
	}

	/**
	 * Build one CookieConsent language translation block.
	 *
	 * @param array  $texts           Banner strings.
	 * @param array  $all_categories  Enabled categories.
	 * @param bool   $show_reject_all Whether reject button is shown.
	 * @param string $footer_html     Consent modal footer HTML.
	 * @return array<string, mixed>
	 */
	private function build_cc_translation( array $texts, array $all_categories, bool $show_reject_all, string $footer_html ): array {
		$sections = array(
			array(
				'title'       => $texts['preferences_intro_title'] ?? '',
				'description' => $texts['preferences_intro_description'] ?? '',
			),
		);

		foreach ( $all_categories as $id => $category ) {
			$sections[] = array(
				'title'          => $texts[ $id . '_label' ] ?? ( $category['label'] ?? $id ),
				'description'    => $texts[ $id . '_description' ] ?? ( $category['description'] ?? '' ),
				'linkedCategory' => $id,
			);
		}

		return array(
			'consentModal' => array(
				'title'              => $texts['consent_modal_title'] ?? '',
				'description'        => $texts['consent_modal_description'] ?? '',
				'acceptAllBtn'       => $texts['accept_all_btn'] ?? '',
				'acceptNecessaryBtn' => $show_reject_all ? ( $texts['accept_necessary_btn'] ?? '' ) : '',
				'showPreferencesBtn' => $texts['show_preferences_btn'] ?? '',
				'footer'             => $footer_html,
			),
			'preferencesModal' => array(
				'title'              => $texts['preferences_modal_title'] ?? '',
				'acceptAllBtn'       => $texts['accept_all_btn'] ?? '',
				'acceptNecessaryBtn' => $show_reject_all ? ( $texts['accept_necessary_btn'] ?? '' ) : '',
				'savePreferencesBtn' => $texts['save_preferences_btn'] ?? '',
				'closeIconLabel'     => $texts['close_icon_label'] ?? '',
				'sections'           => $sections,
			),
		);
	}

	/**
	 * Map admin position slug to CookieConsent modal position.
	 *
	 * @param string $position Admin position value.
	 * @return string
	 */
	private static function map_consent_modal_position( string $position ): string {
		$normalized = strtolower( str_replace( ' ', '-', trim( $position ) ) );

		$map = array(
			'bottom-left'   => 'bottom left',
			'bottom-center' => 'bottom center',
			'bottom-right'  => 'bottom right',
			'center'        => 'middle center',
			'middle-center' => 'middle center',
			'top-left'      => 'top left',
			'top-center'    => 'top center',
			'top-right'     => 'top right',
		);

		if ( isset( $map[ $normalized ] ) ) {
			return $map[ $normalized ];
		}

		$spaced = str_replace( '-', ' ', $normalized );
		$valid  = array(
			'top',
			'bottom',
			'middle',
			'top left',
			'top center',
			'top right',
			'middle left',
			'middle center',
			'middle right',
			'bottom left',
			'bottom center',
			'bottom right',
		);

		if ( in_array( $spaced, $valid, true ) ) {
			return $spaced;
		}

		return 'bottom right';
	}
}
