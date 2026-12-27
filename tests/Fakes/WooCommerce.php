<?php
/**
 * Minimal replacements of the classes and functions of WooCommerce, which our support uses.
 *
 * Load this file only in tests, which run in their own process: other tests must not find WooCommerce.
 *
 * @package external-files-in-media-library
 */

/**
 * A downloadable file of a product.
 */
class WC_Product_Download {
	/**
	 * Constructor.
	 *
	 * @param string $file The path.
	 */
	public function __construct( private string $file ) {}

	/**
	 * Return the path.
	 *
	 * @return string
	 */
	public function get_file(): string {
		return $this->file;
	}
}

/**
 * A product.
 */
class WC_Product {
	/**
	 * The IDs of the gallery images.
	 *
	 * @var array<int,int>
	 */
	public array $gallery = array();

	/**
	 * The ID of the main image.
	 *
	 * @var int
	 */
	public int $image = 0;

	/**
	 * How often the product has been saved.
	 *
	 * @var int
	 */
	public int $saved = 0;

	/**
	 * Constructor.
	 *
	 * @param int                            $id           The ID.
	 * @param bool                           $downloadable Whether it is downloadable.
	 * @param array<int,WC_Product_Download> $downloads    The files.
	 */
	public function __construct( private int $id, public bool $downloadable = false, public array $downloads = array() ) {}

	/**
	 * Return the ID.
	 *
	 * @return int
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Return whether the product is downloadable.
	 *
	 * @return bool
	 */
	public function is_downloadable(): bool {
		return $this->downloadable;
	}

	/**
	 * Return the files.
	 *
	 * @return array<int,WC_Product_Download>
	 */
	public function get_downloads(): array {
		return $this->downloads;
	}

	/**
	 * Set the gallery images.
	 *
	 * @param array<int,int> $ids The IDs.
	 *
	 * @return void
	 */
	public function set_gallery_image_ids( array $ids ): void {
		$this->gallery = $ids;
	}

	/**
	 * Save the product.
	 *
	 * @return int
	 */
	public function save(): int {
		++$this->saved;
		return $this->id;
	}
}

/**
 * The importer for CSV files.
 */
class WC_Product_CSV_Importer_Controller {
	/**
	 * Return the URL of the next step.
	 *
	 * @param string $step The actual step.
	 *
	 * @return string
	 */
	public function get_next_step_link( string $step ): string {
		return admin_url( 'edit.php?post_type=product&page=product_importer&after=' . $step );
	}
}

/**
 * Set the main image of a product.
 *
 * @param int        $attachment_id The image.
 * @param WC_Product $product       The product.
 *
 * @return void
 */
function wc_product_attach_featured_image( int $attachment_id, WC_Product $product ): void {
	$product->image = $attachment_id;
}
