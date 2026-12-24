<?php

namespace WooOffersLib\Mpdf\Http;

use WooOffersLib\Psr\Http\Message\RequestInterface;

interface ClientInterface
{

	public function sendRequest(RequestInterface $request);

}
