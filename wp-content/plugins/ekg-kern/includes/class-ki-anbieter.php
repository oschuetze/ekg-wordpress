<?php
/**
 * Cloudflare als Anbieter für die KI-Schnittstelle von WordPress. Unter Einstellungen > Konnektoren steht er nicht, dort zeigt WordPress nur Anbieter mit eigenem Schlüssel. Geladen von ki-wordpress.php.
 *
 * Alle Anfragen gehen durch ekg_ki_text(). Damit gelten derselbe Zugang, dieselbe Zählung und dieselbe Warnung wie für Predigten und Social Media.
 */
defined( 'ABSPATH' ) || exit;

use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\Contracts\ProviderInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;

final class EKG_KI_Anbieter implements ProviderInterface {
	public const ID = 'ekg-cloudflare';

	/** Ohne Anmeldeverfahren: WordPress fragt dann nicht nach einem eigenen Schlüssel, der Zugang steht unter Gemeinde > KI-Zugang. */
	public static function metadata(): ProviderMetadata {
		return new ProviderMetadata( self::ID, 'Cloudflare (KI-Zugang der Gemeinde)', ProviderTypeEnum::cloud(), null, null, 'Texte mit Cloudflare Workers AI. Der Zugang steht unter Gemeinde > KI-Zugang, hier ist nichts einzutragen.' );
	}

	public static function model( string $modelId, ?ModelConfig $modelConfig = null ): ModelInterface {
		$modell = new EKG_KI_Textmodell( self::modelMetadataDirectory()->getModelMetadata( $modelId ) );
		if ( $modelConfig ) {
			$modell->setConfig( $modelConfig );
		}
		return $modell;
	}

	public static function availability(): ProviderAvailabilityInterface {
		return new class() implements ProviderAvailabilityInterface {
			public function isConfigured(): bool {
				return ekg_ki_bereit();
			}
		};
	}

	public static function modelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new EKG_KI_Modelle();
	}
}

final class EKG_KI_Modelle implements ModelMetadataDirectoryInterface {
	/** Nur was ekg_ki_text() kann. Bilder, Gespräche und Werkzeuge fehlen, Funktionen dafür bleiben im Editor aus. */
	public function listModelMetadata(): array {
		return array( new ModelMetadata( EKG_KI_TEXT, 'Gemma (Cloudflare)', array( CapabilityEnum::textGeneration() ), array(
			new SupportedOption( OptionEnum::systemInstruction() ),
			new SupportedOption( OptionEnum::temperature() ),
			new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
			new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::text() ) ) ),
			new SupportedOption( OptionEnum::outputMimeType(), array( 'text/plain' ) ),
		) ) );
	}

	public function hasModelMetadata( string $modelId ): bool {
		return EKG_KI_TEXT === $modelId;
	}

	public function getModelMetadata( string $modelId ): ModelMetadata {
		if ( ! $this->hasModelMetadata( $modelId ) ) {
			throw new InvalidArgumentException( 'Dieses KI-Modell gibt es hier nicht.' );
		}
		return $this->listModelMetadata()[0];
	}
}

final class EKG_KI_Textmodell implements TextGenerationModelInterface, ModelInterface {
	private ModelMetadata $angaben;
	private ModelConfig $einstellung;

	public function __construct( ModelMetadata $angaben ) {
		$this->angaben     = $angaben;
		$this->einstellung = new ModelConfig();
	}

	public function metadata(): ModelMetadata {
		return $this->angaben;
	}

	public function providerMetadata(): ProviderMetadata {
		return EKG_KI_Anbieter::metadata();
	}

	public function setConfig( ModelConfig $config ): void {
		$this->einstellung = $config;
	}

	public function getConfig(): ModelConfig {
		return $this->einstellung;
	}

	public function generateTextResult( array $prompt ): GenerativeAiResult {
		$text = array();
		foreach ( $prompt as $nachricht ) {
			foreach ( $nachricht->getParts() as $teil ) {
				$text[] = (string) $teil->getText();
			}
		}
		$antwort = ekg_ki_text( (string) $this->einstellung->getSystemInstruction(), implode( "\n\n", $text ), $this->angaben->getId(), $this->einstellung->getTemperature() ?? 0.3 );
		if ( is_wp_error( $antwort ) ) {
			throw new RuntimeException( $antwort->get_error_message() );   // WordPress macht daraus wieder einen WP_Error, der Text steht dann im Editor
		}
		return new GenerativeAiResult(
			wp_generate_uuid4(),
			array( new Candidate( new ModelMessage( array( new MessagePart( $antwort ) ) ), FinishReasonEnum::stop() ) ),
			new TokenUsage( 0, 0, 0 ),   // den Verbrauch zählt ki-verbrauch.php
			$this->providerMetadata(),
			$this->angaben
		);
	}
}
