<?php

namespace MediaWiki\Extension\EquationNumbering;

use Wikimedia\Parsoid\DOM\Node;
use Wikimedia\Parsoid\Ext\DOMProcessor;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Utils\DOMCompat;

/**
 * Fills in the equation references of a page rendered by Parsoid, which doesn't run the
 * ParserAfterTidy hook. See EquationNumbering::renderRefEquation().
 */
class ParsoidReferenceProcessor extends DOMProcessor {

    /**
     * @inheritDoc
     */
    public function wtPostprocess( ParsoidExtensionAPI $extApi, Node $root, array $options ): void {
        $numbers = [];
        foreach ( DOMCompat::querySelectorAll( $root, 'div.equation-container[id]' ) as $equation ) {
            // Not the first .equation-number inside, which may be that of a nested equation
            $number = DOMCompat::getLastElementChild( $equation );
            $numbers[$equation->getAttribute( 'id' )] ??= $number ? $number->textContent : '';
        }

        $references = DOMCompat::querySelectorAll( $root, 'span.equation-ref[data-equation-label]' );
        foreach ( $references as $reference ) {
            $label = $reference->getAttribute( 'data-equation-label' );
            $reference->removeAttribute( 'data-equation-label' );
            $number = $numbers[EquationNumbering::getElementId( $label )] ?? null;
            $link = DOMCompat::querySelector( $reference, 'a' );

            if ( $number === null || !$link ) {
                $reference->setAttribute( 'class', 'error' );
                $reference->setAttribute( 'style', EquationNumbering::ERROR_STYLE );
                $reference->textContent = EquationNumbering::getErrorText( $label );
                continue;
            }

            $link->textContent = $number;
        }
    }
}
