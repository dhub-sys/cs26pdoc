<?php

namespace WooOffersLib\Mpdf\Tag;

use WooOffersLib\Mpdf\Strict;

use WooOffersLib\Mpdf\Cache;
use WooOffersLib\Mpdf\Color\ColorConverter;
use WooOffersLib\Mpdf\CssManager;
use WooOffersLib\Mpdf\Form;
use WooOffersLib\Mpdf\Image\ImageProcessor;
use WooOffersLib\Mpdf\Language\LanguageToFontInterface;
use WooOffersLib\Mpdf\Mpdf;
use WooOffersLib\Mpdf\Otl;
use WooOffersLib\Mpdf\SizeConverter;
use WooOffersLib\Mpdf\TableOfContents;

abstract class Tag
{

	use Strict;

	/**
	 * @var \WooOffersLib\Mpdf\Mpdf
	 */
	protected $mpdf;

	/**
	 * @var \WooOffersLib\Mpdf\Cache
	 */
	protected $cache;

	/**
	 * @var \WooOffersLib\Mpdf\CssManager
	 */
	protected $cssManager;

	/**
	 * @var \WooOffersLib\Mpdf\Form
	 */
	protected $form;

	/**
	 * @var \WooOffersLib\Mpdf\Otl
	 */
	protected $otl;

	/**
	 * @var \WooOffersLib\Mpdf\TableOfContents
	 */
	protected $tableOfContents;

	/**
	 * @var \WooOffersLib\Mpdf\SizeConverter
	 */
	protected $sizeConverter;

	/**
	 * @var \WooOffersLib\Mpdf\Color\ColorConverter
	 */
	protected $colorConverter;

	/**
	 * @var \WooOffersLib\Mpdf\Image\ImageProcessor
	 */
	protected $imageProcessor;

	/**
	 * @var \WooOffersLib\Mpdf\Language\LanguageToFontInterface
	 */
	protected $languageToFont;

	const ALIGN = [
		'left' => 'L',
		'center' => 'C',
		'right' => 'R',
		'top' => 'T',
		'text-top' => 'TT',
		'middle' => 'M',
		'baseline' => 'BS',
		'bottom' => 'B',
		'text-bottom' => 'TB',
		'justify' => 'J'
	];

	public function __construct(
		Mpdf $mpdf,
		Cache $cache,
		CssManager $cssManager,
		Form $form,
		Otl $otl,
		TableOfContents $tableOfContents,
		SizeConverter $sizeConverter,
		ColorConverter $colorConverter,
		ImageProcessor $imageProcessor,
		LanguageToFontInterface $languageToFont
	) {

		$this->mpdf = $mpdf;
		$this->cache = $cache;
		$this->cssManager = $cssManager;
		$this->form = $form;
		$this->otl = $otl;
		$this->tableOfContents = $tableOfContents;
		$this->sizeConverter = $sizeConverter;
		$this->colorConverter = $colorConverter;
		$this->imageProcessor = $imageProcessor;
		$this->languageToFont = $languageToFont;
	}

	public function getTagName()
	{
		$tag = get_class($this);
		return strtoupper(str_replace('WooOffersLib\Mpdf\Tag\\', '', $tag));
	}

	protected function getAlign($property)
	{
		$property = strtolower($property);
		return array_key_exists($property, self::ALIGN) ? self::ALIGN[$property] : '';
	}

	abstract public function open($attr, &$ahtml, &$ihtml);

	abstract public function close(&$ahtml, &$ihtml);

}
