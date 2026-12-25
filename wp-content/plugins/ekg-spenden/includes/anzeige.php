<?php
/** Blöcke: Spendenformular, Bankverbindung und Spendenknopf. */
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function (): void {
	wp_register_style( 'ekg-spenden', plugins_url( 'assets/spenden.css', __DIR__ ), array(), EKG_SPENDEN_VERSION );

	ekg_block( 'spendenformular', 'Spendenformular (Twingle)', 'Lädt das Formular von Twingle sofort. Beim Öffnen der Seite geht dabei die IP-Adresse an Twingle.', 'heart',
		array( 'zweck' => array( 'type' => 'string', 'label' => 'Fester Spendenzweck (freiwillig, so geschrieben wie bei Twingle)', 'default' => '' ) ),
		static function ( array $a ): string {
			$d = ekg_spenden_daten();
			if ( ! $d['twingle'] ) {
				return ekg_leerhinweis( 'Das Spendenformular ist noch nicht eingerichtet: Gemeinde > Spenden.' );
			}
			if ( ekg_ist_vorschau() ) {
				return ekg_leerhinweis( 'Hier erscheint auf der Website das Spendenformular von Twingle.' );
			}
			static $schon = false;
			if ( $schon ) {
				return '';   // Twingle kann nur ein Formular je Seite steuern.
			}
			$schon = true;
			$zweck = trim( $a['zweck'] ) ?: ekg_spenden_zweck( absint( $_GET['projekt'] ?? 0 ) );
			$url   = $zweck ? add_query_arg( 'tw_target_fix', rawurlencode( $zweck ), $d['twingle'] ) : $d['twingle'];
			wp_enqueue_style( 'ekg-spenden' );
			wp_enqueue_script( 'ekg-twingle', 'https://spenden.twingle.de/embed/generic?cid=twingle-widget-iframe', array(), null, array( 'in_footer' => true, 'strategy' => 'async' ) );   // passt die Höhe an
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'spendenformular' ) ) . '>' . ( $zweck ? '<p><strong>Ihre Spende für: ' . esc_html( $zweck ) . '</strong></p>' : '' )
				. '<iframe id="twingle-widget-iframe" src="' . esc_url( $url ) . '" title="Spendenformular von Twingle" allow="payment"></iframe>'
				. '<p class="klein">Das Formular stellt der Dienst Twingle bereit. Erscheint es nicht, <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">öffnen Sie es hier in einem neuen Fenster</a>. Mehr dazu im <a href="' . esc_url( home_url( '/datenschutz/' ) ) . '">Datenschutzhinweis</a>.</p></div>';
		}
	);

	ekg_block( 'bankverbindung', 'Bankverbindung', 'Konto der Gemeinde und Hinweis zur Barzahlung, gepflegt unter Gemeinde > Spenden.', 'bank',
		array( 'zweck' => array( 'type' => 'string', 'label' => 'Verwendungszweck (freiwillig)', 'default' => '' ) ),
		static function ( array $a ): string {
			$d = ekg_spenden_daten();
			if ( ! $d['iban'] ) {
				return ekg_leerhinweis( 'Die Bankverbindung fehlt noch: Gemeinde > Spenden.' );
			}
			wp_enqueue_style( 'ekg-spenden' );
			$zweck = trim( $a['zweck'] ) ?: ekg_spenden_zweck( absint( $_GET['projekt'] ?? 0 ) );
			$html  = '';
			foreach ( array( 'Empfänger' => $d['inhaber'], 'Bank' => $d['bank'], 'IBAN' => $d['iban'], 'BIC' => $d['bic'], 'Verwendungszweck' => $zweck ) as $name => $wert ) {
				$html .= $wert ? '<div><dt>' . $name . '</dt><dd>' . esc_html( $wert ) . '</dd></div>' : '';
			}
			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'bankverbindung' ) ) . '><dl>' . $html . '</dl>' . ( $zweck ? '' : '<p>Bitte geben Sie als Verwendungszweck an, wofür Ihre Spende gedacht ist.</p>' ) . ( $d['bar'] ? '<h3>Bar spenden</h3><p>' . nl2br( esc_html( $d['bar'] ) ) . '</p>' : '' ) . '</div>';
		}
	);

	ekg_block( 'spendenknopf', 'Spendenknopf für ein Projekt', 'Führt zur Spendenseite. Der Zweck ist dort im Formular und bei der Überweisung schon eingetragen.', 'heart',
		array(
			'zweck'   => array( 'type' => 'string', 'label' => 'Spendenzweck (so geschrieben wie bei Twingle)', 'default' => '' ),
			'knopf'   => array( 'type' => 'string', 'label' => 'Beschriftung', 'default' => 'Für dieses Projekt spenden' ),
		),
		static function ( array $a, string $inhalt, $block ): string {
			$url = home_url( '/spenden/' );
			$url = trim( $a['zweck'] ) ? add_query_arg( 'projekt', ekg_block_inhalt( $block ), $url ) : $url;
			return '<p ' . get_block_wrapper_attributes() . '><a class="btn" href="' . esc_url( $url ) . '">' . esc_html( $a['knopf'] ?: 'Spenden' ) . '</a></p>';
		},
		'ueberall'
	);
} );
