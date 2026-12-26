<?php
/**
 * File with a provider for AI, which returns prepared answers.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Fakes;

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\AbstractProvider;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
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

/**
 * Object for a provider for AI without any request.
 */
class AI_Provider extends AbstractProvider {
	/**
	 * The answer.
	 *
	 * @var string
	 */
	public static string $answer = '';

	/**
	 * The last request.
	 *
	 * @var string
	 */
	public static string $prompt = '';

	/**
	 * Return the data of the provider.
	 *
	 * @return ProviderMetadata
	 */
	protected static function createProviderMetadata(): ProviderMetadata {
		return new ProviderMetadata( 'efml-test', 'EFML Test', ProviderTypeEnum::cloud() );
	}

	/**
	 * Return that the provider is available.
	 *
	 * @return ProviderAvailabilityInterface
	 */
	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new class() implements ProviderAvailabilityInterface {
			/**
			 * Return that the provider is configured.
			 *
			 * @return bool
			 */
			public function isConfigured(): bool {
				return true;
			}
		};
	}

	/**
	 * Return the data of the model.
	 *
	 * @return ModelMetadata
	 */
	public static function get_model_metadata(): ModelMetadata {
		return new ModelMetadata(
			'efml-test-model',
			'EFML Test',
			array( CapabilityEnum::textGeneration() ),
			array(
				new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
				new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::text() ) ) ),
				new SupportedOption( OptionEnum::systemInstruction() ),
				new SupportedOption( OptionEnum::outputMimeType() ),
				new SupportedOption( OptionEnum::outputSchema() ),
			)
		);
	}

	/**
	 * Return the list of models.
	 *
	 * @return ModelMetadataDirectoryInterface
	 */
	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new class() implements ModelMetadataDirectoryInterface {
			/**
			 * Return the models.
			 *
			 * @return array<int,ModelMetadata>
			 */
			public function listModelMetadata(): array {
				return array( AI_Provider::get_model_metadata() );
			}

			/**
			 * Return whether a model exists.
			 *
			 * @param string $model_id The model.
			 *
			 * @return bool
			 */
			public function hasModelMetadata( string $model_id ): bool {
				return 'efml-test-model' === $model_id;
			}

			/**
			 * Return a model.
			 *
			 * @param string $model_id The model.
			 *
			 * @return ModelMetadata
			 */
			public function getModelMetadata( string $model_id ): ModelMetadata {
				return AI_Provider::get_model_metadata();
			}
		};
	}

	/**
	 * Return the model.
	 *
	 * @param ModelMetadata    $model_metadata    The data of the model.
	 * @param ProviderMetadata $provider_metadata The data of the provider.
	 *
	 * @return ModelInterface
	 */
	protected static function createModel( ModelMetadata $model_metadata, ProviderMetadata $provider_metadata ): ModelInterface {
		return new class( $model_metadata, $provider_metadata ) implements ModelInterface, TextGenerationModelInterface {
			/**
			 * The configuration.
			 *
			 * @var ModelConfig
			 */
			private ModelConfig $config;

			/**
			 * Create the model.
			 *
			 * @param ModelMetadata    $model    The data of the model.
			 * @param ProviderMetadata $provider The data of the provider.
			 */
			public function __construct( private ModelMetadata $model, private ProviderMetadata $provider ) {
				$this->config = new ModelConfig();
			}

			/**
			 * Return the data of the model.
			 *
			 * @return ModelMetadata
			 */
			public function metadata(): ModelMetadata {
				return $this->model;
			}

			/**
			 * Return the data of the provider.
			 *
			 * @return ProviderMetadata
			 */
			public function providerMetadata(): ProviderMetadata {
				return $this->provider;
			}

			/**
			 * Set the configuration.
			 *
			 * @param ModelConfig $config The configuration.
			 *
			 * @return void
			 */
			public function setConfig( ModelConfig $config ): void {
				$this->config = $config;
			}

			/**
			 * Return the configuration.
			 *
			 * @return ModelConfig
			 */
			public function getConfig(): ModelConfig {
				return $this->config;
			}

			/**
			 * Return the prepared answer.
			 *
			 * @param array<int,\WordPress\AiClient\Messages\DTO\Message> $prompt The messages.
			 *
			 * @return GenerativeAiResult
			 */
			public function generateTextResult( array $prompt ): GenerativeAiResult {
				AI_Provider::$prompt = $this->config->getSystemInstruction() . wp_json_encode( $prompt );
				return new GenerativeAiResult( 'test', array( new Candidate( new ModelMessage( array( new MessagePart( AI_Provider::$answer ) ) ), FinishReasonEnum::stop() ) ), new TokenUsage( 1, 1, 2 ), $this->provider, $this->model );
			}
		};
	}
}
