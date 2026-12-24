<?php

namespace WooOffersLib\Mpdf\File;

class LocalContentLoader implements \WooOffersLib\Mpdf\File\LocalContentLoaderInterface
{

	public function load($path)
	{
		return file_get_contents($path);
	}

}
