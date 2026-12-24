<?php

namespace WooOffersLib\Mpdf\PsrLogAwareTrait;

use WooOffersLib\Psr\Log\LoggerInterface;

trait PsrLogAwareTrait 
{

	/**
	 * @var \WooOffersLib\Psr\Log\LoggerInterface
	 */
	protected $logger;

	public function setLogger(LoggerInterface $logger): void
	{
		$this->logger = $logger;
	}
	
}
