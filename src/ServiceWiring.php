<?php

use MediaWiki\Extension\EquationNumbering\EquationNumbering;
use MediaWiki\MediaWikiServices;

return [
	'EquationNumbering' => static function ( MediaWikiServices $services ): EquationNumbering {
		return new EquationNumbering();
	},
];
