<?php

namespace MediaWiki\Extension\EquationNumbering;

use MediaWiki\Message\Message;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Parser\Sanitizer;
use WeakMap;

class EquationNumbering {

    /**
     * Shown instead of the number while the referenced equation has not been reached yet.
     */
    private const PENDING_NUMBER = '?';

    public const ERROR_STYLE = 'color: red; font-weight: bold;';

    /**
     * Equation counter and [ element id => number ] map of every parser.
     *
     * @var WeakMap|null
     */
    private $parserStates = null;

    /**
     * @return WeakMap
     */
    private function getParserStates(): WeakMap {
        if ( $this->parserStates === null ) {
            $this->parserStates = new WeakMap();
        }
        return $this->parserStates;
    }

    /**
     * @param Parser $parser
     */
    public function clearState( Parser $parser ): void {
        $states = $this->getParserStates();
        if ( isset( $states[$parser] ) ) {
            unset( $states[$parser] );
        }
    }

    /**
     * Get the id of the element that holds the equation with the given label.
     *
     * @param string $label
     * @return string Not escaped for HTML
     */
    public static function getElementId( string $label ): string {
        return Sanitizer::escapeIdForAttribute( $label );
    }

    /**
     * @param string $label
     * @return string Plain text
     */
    public static function getErrorText( string $label ): string {
        return 'Equation reference not found: ' . $label;
    }

    /**
     * @param Parser $parser
     * @param PPFrame $frame
     * @param array $args
     * @return array
     */
    public function renderAutoNumEquation( Parser $parser, PPFrame $frame, array $args ): array {
        // The number changes on every call, so templates that use this can't be cached
        $frame->setVolatile();

        $expressionWikitext = isset( $args[0] ) ? trim( $frame->expand( $args[0] ) ) : '';
        $label = isset( $args[1] ) ? trim( $frame->expand( $args[1] ) ) : '';

        $states = $this->getParserStates();
        $state = $states[$parser] ?? [ 'counter' => 0, 'labels' => [] ];

        $number = ++$state['counter'];
        $id = self::getElementId( $label !== '' ? $label : 'eqnum-' . $number );

        // The first equation with a label keeps it, so that the number and the target of the
        // references agree. Any later one is numbered, but gets no id: ids have to be unique.
        $isDuplicate = isset( $state['labels'][$id] );
        if ( !$isDuplicate ) {
            $state['labels'][$id] = $number;
        } elseif ( $label !== '' ) {
            $parser->getOutput()->addWarningMsg(
                'equationnumbering-duplicate-label-warning',
                Message::plaintextParam( $label )
            );
            $parser->addTrackingCategory( 'equationnumbering-duplicate-label-category' );
        }
        $states[$parser] = $state;

        if ( $parser->getOutputType() === Parser::OT_HTML ) {
            $idAttribute = $isDuplicate ? '' : ' id="' . htmlspecialchars( $id ) . '"';
            $expression = $parser->recursiveTagParse( $expressionWikitext, $frame );
            $flags = [ 'noparse' => true, 'isHTML' => true ];
        } else {
            // Parsoid (and Special:ExpandTemplates) ask for wikitext, and parse it themselves
            $idAttribute = $isDuplicate ? '' : ' id="' . wfEscapeWikiText( $id ) . '"';
            $expression = $expressionWikitext;
            $flags = [ 'noparse' => true ];
        }

        $output = '<div class="equation-container"' . $idAttribute . '>';
        $output .= '<span class="equation-expr">' . $expression . '</span>';
        $output .= '<span class="equation-number">(' . $number . ')</span>';
        $output .= '</div>';

        return [ 'text' => $output ] + $flags;
    }

    /**
     * @param Parser $parser
     * @param PPFrame $frame
     * @param array $args
     * @return array
     */
    public function renderRefEquation( Parser $parser, PPFrame $frame, array $args ): array {
        // The result depends on the equations seen so far, so templates that use this can't be cached
        $frame->setVolatile();

        $label = isset( $args[0] ) ? trim( $frame->expand( $args[0] ) ) : '';
        $state = $this->getParserStates()[$parser] ?? null;
        $number = $state['labels'][self::getElementId( $label )] ?? self::PENDING_NUMBER;

        if ( $parser->getOutputType() !== Parser::OT_HTML ) {
            // ParsoidReferenceProcessor finishes this once the whole page has been parsed
            $target = strtr( $label, [
                '%' => '%25', '<' => '%3C', '>' => '%3E', '[' => '%5B', ']' => '%5D',
                '{' => '%7B', '|' => '%7C', '}' => '%7D', "'" => '%27', '&' => '%26'
            ] );
            return [
                'text' => '<span class="equation-ref" data-equation-label="' . wfEscapeWikiText( $label ) . '">' .
                    "[[#$target|($number)]]</span>",
                'noparse' => true
            ];
        }

        $href = '#' . Sanitizer::escapeIdForLink( $label );
        $output = '<a class="equation-ref"';
        if ( $number === self::PENDING_NUMBER ) {
            // The equation may come later: resolveReferences() finishes this at the end of the page
            $output .= ' data-equation-label="' . htmlspecialchars( $label ) . '"';
        }
        $output .= ' href="' . htmlspecialchars( $href ) . '">(' . $number . ')</a>';

        return [ 'text' => $output, 'noparse' => true, 'isHTML' => true ];
    }

    /**
     * Fill in the references that were found before their equation.
     *
     * @param Parser $parser
     * @param string &$text HTML of the whole page
     */
    public function resolveReferences( Parser $parser, string &$text ): void {
        if ( !str_contains( $text, 'data-equation-label=' ) ) {
            return;
        }
        $labels = $this->getParserStates()[$parser]['labels'] ?? [];

        $text = preg_replace_callback(
            '!<a class="equation-ref" data-equation-label="([^"]*)" (href="[^"]*")>\(\?\)</a>!',
            static function ( array $matches ) use ( $labels ): string {
                $label = html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5 );
                $number = $labels[self::getElementId( $label )] ?? null;
                if ( $number === null ) {
                    return '<span class="error" style="' . self::ERROR_STYLE . '">' .
                        htmlspecialchars( self::getErrorText( $label ) ) . '</span>';
                }
                return '<a class="equation-ref" ' . $matches[2] . '>(' . $number . ')</a>';
            },
            $text
        );
    }
}
