<?php

namespace MediaWiki\Extension\EquationNumbering;

use MediaWiki\Extension\EquationNumbering\EquationNumbering;
use MediaWiki\Hook\ParserAfterTidyHook;
use MediaWiki\Hook\ParserFirstCallInitHook;
use MediaWiki\Hook\ParserClearStateHook;
use MediaWiki\Parser\Parser;

class HookHandler implements ParserFirstCallInitHook, ParserClearStateHook, ParserAfterTidyHook {

    private $service;

    public function __construct( EquationNumbering $service ) {
        $this->service = $service;
    }

    /**
     * @param Parser $parser
     * @return void
     */
    public function onParserFirstCallInit( $parser ): void {
        $parser->setFunctionHook( 'autoeq', [ $this->service, 'renderAutoNumEquation' ], Parser::SFH_OBJECT_ARGS );
        $parser->setFunctionHook( 'refeq', [ $this->service, 'renderRefEquation' ], Parser::SFH_OBJECT_ARGS );
    }

    /**
     * @param Parser $parser
     * @return void
     */
    public function onParserClearState( $parser ): void {
        $this->service->clearState( $parser );
    }

    /**
     * @param Parser $parser
     * @param string &$text
     * @return void
     */
    public function onParserAfterTidy( $parser, &$text ): void {
        $this->service->resolveReferences( $parser, $text );
    }
}
