<?php
/**
 * Settings admin page.
 *
 * @package WpAutoCorrection
 */

declare(strict_types=1);

namespace WpAutoCorrection\Admin;

use WpAutoCorrection\Profile\StyleProfile;
use WpAutoCorrection\Semantic\PatternStore;
use WpAutoCorrection\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and saves plugin settings.
 */
final class SettingsPage {

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_wpac_clear_patterns', array( $this, 'clear_patterns' ) );
		add_action( 'admin_post_wpac_save_profile', array( $this, 'save_profile' ) );
	}

	/**
	 * Add settings submenu under Settings.
	 */
	public function add_menu(): void {
		add_options_page(
			__( 'WP Auto Correction', 'wp-auto-correction' ),
			__( 'Auto Correction', 'wp-auto-correction' ),
			'manage_options',
			'wp-auto-correction',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register setting.
	 */
	public function register_settings(): void {
		register_setting(
			'wpac_settings_group',
			Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Save style profile extras.
	 */
	public function save_profile(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'wp-auto-correction' ) );
		}
		check_admin_referer( 'wpac_save_profile' );

		( new StyleProfile() )->update_extras(
			array(
				'ignored_pattern_keys'         => isset( $_POST['ignored_pattern_keys'] ) ? wp_unslash( (string) $_POST['ignored_pattern_keys'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'notes'                        => isset( $_POST['profile_notes'] ) ? wp_unslash( (string) $_POST['profile_notes'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'preferred_sentence_max_words' => isset( $_POST['preferred_sentence_max_words'] ) ? (int) $_POST['preferred_sentence_max_words'] : 28,
			)
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => 'wp-auto-correction',
					'profile_saved'   => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Clear learned semantic patterns.
	 */
	public function clear_patterns(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'wp-auto-correction' ) );
		}
		check_admin_referer( 'wpac_clear_patterns' );
		( new PatternStore() )->clear();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'wp-auto-correction',
					'patterns_cleared' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Render settings page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = Settings::all();
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$dict       = isset( $settings['custom_dictionary'] ) && is_array( $settings['custom_dictionary'] )
			? implode( "\n", $settings['custom_dictionary'] )
			: '';
		$patterns   = ( new PatternStore() )->all();
		$profile    = ( new StyleProfile() )->snapshot();
		?>
		<div class="wrap wpac-settings">
			<h1><?php echo esc_html__( 'WP Auto Correction', 'wp-auto-correction' ); ?></h1>
			<p><?php echo esc_html__( 'Stufen 1–6: Tippfehler, Verständlichkeit, Live-Hilfe, Vorlesen, Stilprofil, Bulk-Aufräumen.', 'wp-auto-correction' ); ?></p>

			<?php if ( isset( $_GET['patterns_cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Gelernte Muster gelöscht.', 'wp-auto-correction' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['profile_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Stilprofil gespeichert.', 'wp-auto-correction' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'wpac_settings_group' ); ?>

				<h2><?php esc_html_e( 'Stufe 1 – Rechtschreibung', 'wp-auto-correction' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="wpac_language"><?php esc_html_e( 'Sprache', 'wp-auto-correction' ); ?></label>
						</th>
						<td>
							<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[language]" id="wpac_language">
								<?php foreach ( $this->languages() as $code => $label ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings['language'], $code ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Inhaltstypen', 'wp-auto-correction' ); ?></th>
						<td>
							<?php foreach ( $post_types as $type ) : ?>
								<label style="display:block;margin-bottom:4px;">
									<input
										type="checkbox"
										name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[post_types][]"
										value="<?php echo esc_attr( $type->name ); ?>"
										<?php checked( in_array( $type->name, (array) $settings['post_types'], true ) ); ?>
									/>
									<?php echo esc_html( $type->labels->singular_name ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Titel mitkorrigieren', 'wp-auto-correction' ); ?></th>
						<td>
							<label>
								<input
									type="checkbox"
									name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[correct_title]"
									value="1"
									<?php checked( ! empty( $settings['correct_title'] ) ); ?>
								/>
								<?php esc_html_e( 'Auch den Beitragstitel prüfen', 'wp-auto-correction' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="wpac_mode"><?php esc_html_e( 'Tippfehler-Automatik', 'wp-auto-correction' ); ?></label>
						</th>
						<td>
							<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[auto_apply_mode]" id="wpac_mode">
								<option value="safe" <?php selected( $settings['auto_apply_mode'], 'safe' ); ?>>
									<?php esc_html_e( 'Sicher (empfohlen) – nur eindeutige Tippfehler automatisch', 'wp-auto-correction' ); ?>
								</option>
								<option value="aggressive" <?php selected( $settings['auto_apply_mode'], 'aggressive' ); ?>>
									<?php esc_html_e( 'Mutig – mehr automatische Korrekturen', 'wp-auto-correction' ); ?>
								</option>
								<option value="review_all" <?php selected( $settings['auto_apply_mode'], 'review_all' ); ?>>
									<?php esc_html_e( 'Alles prüfen – keine Automatik, nur Rückfragen', 'wp-auto-correction' ); ?>
								</option>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="wpac_dictionary"><?php esc_html_e( 'Eigenes Wörterbuch', 'wp-auto-correction' ); ?></label>
						</th>
						<td>
							<textarea
								name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[custom_dictionary]"
								id="wpac_dictionary"
								rows="5"
								cols="40"
								class="large-text code"
								placeholder="<?php esc_attr_e( 'Ein Wort pro Zeile (z. B. Markennamen)', 'wp-auto-correction' ); ?>"
							><?php echo esc_textarea( $dict ); ?></textarea>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Rechtschreib-Dienst', 'wp-auto-correction' ); ?></th>
						<td>
							<label style="display:block;margin-bottom:8px;">
								<input type="radio" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[provider]" value="languagetool_free" <?php checked( $settings['provider'], 'languagetool_free' ); ?> />
								<?php esc_html_e( 'LanguageTool kostenlos (ohne API-Key)', 'wp-auto-correction' ); ?>
							</label>
							<label style="display:block;margin-bottom:8px;">
								<input type="radio" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[provider]" value="languagetool_pro" <?php checked( $settings['provider'], 'languagetool_pro' ); ?> />
								<?php esc_html_e( 'LanguageTool Pro (API-Key)', 'wp-auto-correction' ); ?>
							</label>
							<input
								type="password"
								name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[pro_api_key]"
								value="<?php echo esc_attr( (string) $settings['pro_api_key'] ); ?>"
								class="regular-text"
								autocomplete="off"
								placeholder="<?php esc_attr_e( 'LanguageTool Pro API-Key', 'wp-auto-correction' ); ?>"
							/>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Stufe 2 – Verständlichkeit (semantisch)', 'wp-auto-correction' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Prüft, ob Sätze klar sind. Triviales wird direkt geändert, stärkere Eingriffe nur nach Rückfrage. Mit „Ähnliche Probleme genauso beheben“ lernt das Plugin deine Entscheidungen.', 'wp-auto-correction' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Semantik aktiv', 'wp-auto-correction' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[semantic_enabled]" value="1" <?php checked( ! empty( $settings['semantic_enabled'] ) ); ?> />
								<?php esc_html_e( 'Nach der Rechtschreibung auch Verständlichkeit prüfen', 'wp-auto-correction' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpac_sem_provider"><?php esc_html_e( 'Semantik-Dienst', 'wp-auto-correction' ); ?></label></th>
						<td>
							<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[semantic_provider]" id="wpac_sem_provider">
								<option value="heuristic" <?php selected( $settings['semantic_provider'], 'heuristic' ); ?>><?php esc_html_e( 'Lokale Heuristik (kostenlos, ohne KI)', 'wp-auto-correction' ); ?></option>
								<option value="ollama" <?php selected( $settings['semantic_provider'], 'ollama' ); ?>><?php esc_html_e( 'Ollama lokal (kostenlos, starke Semantik)', 'wp-auto-correction' ); ?></option>
								<option value="groq" <?php selected( $settings['semantic_provider'], 'groq' ); ?>><?php esc_html_e( 'Groq API (Pro-Key)', 'wp-auto-correction' ); ?></option>
								<option value="openai" <?php selected( $settings['semantic_provider'], 'openai' ); ?>><?php esc_html_e( 'OpenAI API (Pro-Key)', 'wp-auto-correction' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpac_sem_mode"><?php esc_html_e( 'Semantik-Automatik', 'wp-auto-correction' ); ?></label></th>
						<td>
							<select name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[semantic_auto_mode]" id="wpac_sem_mode">
								<option value="trivial" <?php selected( $settings['semantic_auto_mode'], 'trivial' ); ?>><?php esc_html_e( 'Nur Triviales automatisch (empfohlen)', 'wp-auto-correction' ); ?></option>
								<option value="aggressive" <?php selected( $settings['semantic_auto_mode'], 'aggressive' ); ?>><?php esc_html_e( 'Mutig – auch sichere mittlere Eingriffe', 'wp-auto-correction' ); ?></option>
								<option value="off" <?php selected( $settings['semantic_auto_mode'], 'off' ); ?>><?php esc_html_e( 'Nichts automatisch (außer gelernte Muster)', 'wp-auto-correction' ); ?></option>
								<option value="review_all" <?php selected( $settings['semantic_auto_mode'], 'review_all' ); ?>><?php esc_html_e( 'Alles nachfragen', 'wp-auto-correction' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Ollama', 'wp-auto-correction' ); ?></th>
						<td>
							<input type="url" class="regular-text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[ollama_endpoint]" value="<?php echo esc_attr( (string) $settings['ollama_endpoint'] ); ?>" placeholder="http://127.0.0.1:11434" />
							<input type="text" class="regular-text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[ollama_model]" value="<?php echo esc_attr( (string) $settings['ollama_model'] ); ?>" placeholder="llama3.2" />
							<p class="description"><?php esc_html_e( 'Endpoint und Modellname, wenn Ollama lokal läuft.', 'wp-auto-correction' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Pro KI-API', 'wp-auto-correction' ); ?></th>
						<td>
							<input type="password" class="regular-text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[semantic_api_key]" value="<?php echo esc_attr( (string) $settings['semantic_api_key'] ); ?>" autocomplete="off" placeholder="<?php esc_attr_e( 'API-Key', 'wp-auto-correction' ); ?>" />
							<input type="text" class="regular-text" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[semantic_model]" value="<?php echo esc_attr( (string) $settings['semantic_model'] ); ?>" placeholder="<?php esc_attr_e( 'Modell (optional)', 'wp-auto-correction' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Gelernte Muster', 'wp-auto-correction' ); ?></th>
						<td>
							<p><?php echo esc_html( sprintf( /* translators: %d: count */ _n( '%d Muster gespeichert', '%d Muster gespeichert', count( $patterns ), 'wp-auto-correction' ), count( $patterns ) ) ); ?></p>
							<?php if ( $patterns ) : ?>
								<ul style="max-height:160px;overflow:auto;background:#fff;border:1px solid #c3c4c7;padding:8px 16px;">
									<?php foreach ( $patterns as $pattern ) : ?>
										<li>
											<code><?php echo esc_html( (string) ( $pattern['pattern_key'] ?? '' ) ); ?></code>
											— <?php echo esc_html( wp_trim_words( (string) ( $pattern['instruction'] ?? '' ), 12 ) ); ?>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Stufe 3 – Hilfe beim Tippen', 'wp-auto-correction' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Live-Schreibhilfe', 'wp-auto-correction' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[live_assist_enabled]" value="1" <?php checked( ! empty( $settings['live_assist_enabled'] ) ); ?> />
								<?php esc_html_e( 'Während des Schreibens sanfte Hinweise in der Seitenleiste zeigen', 'wp-auto-correction' ); ?>
							</label>
							<p>
								<label for="wpac_live_delay"><?php esc_html_e( 'Wartezeit (ms)', 'wp-auto-correction' ); ?></label>
								<input type="number" min="800" max="10000" step="100" id="wpac_live_delay" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[live_assist_delay]" value="<?php echo esc_attr( (string) (int) $settings['live_assist_delay'] ); ?>" />
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Stufe 4 – Vorlesen', 'wp-auto-correction' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Vorlesen aktiv', 'wp-auto-correction' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[read_aloud_enabled]" value="1" <?php checked( ! empty( $settings['read_aloud_enabled'] ) ); ?> />
								<?php esc_html_e( 'Buttons zum Vorlesen im Editor anzeigen (Browser-Sprachausgabe)', 'wp-auto-correction' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Stufe 6 – Bulk', 'wp-auto-correction' ); ?></h2>
				<p><?php esc_html_e( 'Alte Beiträge aufräumen unter Werkzeuge → Auto Correction Bulk.', 'wp-auto-correction' ); ?>
					<a href="<?php echo esc_url( admin_url( 'tools.php?page=wpac-bulk' ) ); ?>"><?php esc_html_e( 'Bulk öffnen', 'wp-auto-correction' ); ?></a>
				</p>

				<?php submit_button( __( 'Einstellungen speichern', 'wp-auto-correction' ) ); ?>
			</form>

			<hr />
			<h2><?php esc_html_e( 'Stufe 5 – Stilprofil', 'wp-auto-correction' ); ?></h2>
			<p><?php echo esc_html( sprintf( __( 'Wörterbuch: %1$d · Gelernte Muster: %2$d', 'wp-auto-correction' ), (int) $profile['dictionary_count'], (int) $profile['pattern_count'] ) ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wpac_save_profile" />
				<?php wp_nonce_field( 'wpac_save_profile' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wpac_max_words"><?php esc_html_e( 'Max. Wörter pro Satz (Ziel)', 'wp-auto-correction' ); ?></label></th>
						<td>
							<input type="number" min="10" max="80" id="wpac_max_words" name="preferred_sentence_max_words" value="<?php echo esc_attr( (string) (int) $profile['preferred_sentence_max_words'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpac_ignored_keys"><?php esc_html_e( 'Ignorierte Muster-Keys', 'wp-auto-correction' ); ?></label></th>
						<td>
							<textarea id="wpac_ignored_keys" name="ignored_pattern_keys" rows="4" class="large-text code"><?php echo esc_textarea( implode( "\n", (array) $profile['ignored_pattern_keys'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Ein Key pro Zeile – diese Semantik-Typen werden nicht mehr gemeldet.', 'wp-auto-correction' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpac_profile_notes"><?php esc_html_e( 'Notizen für die KI', 'wp-auto-correction' ); ?></label></th>
						<td>
							<textarea id="wpac_profile_notes" name="profile_notes" rows="3" class="large-text"><?php echo esc_textarea( (string) $profile['notes'] ); ?></textarea>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Stilprofil speichern', 'wp-auto-correction' ) ); ?>
			</form>

			<?php if ( $patterns ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:1em;">
					<input type="hidden" name="action" value="wpac_clear_patterns" />
					<?php wp_nonce_field( 'wpac_clear_patterns' ); ?>
					<?php submit_button( __( 'Gelernte Muster löschen', 'wp-auto-correction' ), 'delete', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Supported languages.
	 *
	 * @return array<string, string>
	 */
	private function languages(): array {
		return array(
			'de-DE' => 'Deutsch (Deutschland)',
			'de-AT' => 'Deutsch (Österreich)',
			'de-CH' => 'Deutsch (Schweiz)',
			'en-US' => 'English (US)',
			'en-GB' => 'English (UK)',
			'auto'  => 'Automatisch erkennen',
		);
	}
}
