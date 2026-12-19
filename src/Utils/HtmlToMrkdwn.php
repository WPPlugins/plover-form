<?php

namespace Plover\Form\Utils;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Convert html to slack mrkdwn format
 *
 * @since 1.0.0
 */
class HtmlToMrkdwn {
	/**
	 * Convert HTML into Slack mrkdwn text and optional first image URL.
	 *
	 * @param string $html
	 *
	 * @return array{text: string, image: ?string}
	 */
	public function convert( string $html ): array {
		$image = null;

		if ( trim( $html ) === '' ) {
			return [
				'text'  => '',
				'image' => null,
			];
		}

		$doc           = new DOMDocument( '1.0', 'UTF-8' );
		$prevUseErrors = libxml_use_internal_errors( true );

		// Wrap with UTF-8 encoding header to avoid multibyte garbling in DOMDocument.
		$wrapped = '<?xml encoding="utf-8" ?><div id="__html_to_mrkdwn_root__">' . $html . '</div>';
		$loaded  = $doc->loadHTML( $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );

		libxml_clear_errors();
		libxml_use_internal_errors( $prevUseErrors );

		if ( ! $loaded ) {
			return [
				'text'  => html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'image' => null,
			];
		}

		$root = $doc->getElementById( '__html_to_mrkdwn_root__' );
		if ( ! $root instanceof DOMElement ) {
			return [
				'text'  => '',
				'image' => null,
			];
		}

		$raw  = $this->renderChildren( $root, $image, 0 );
		$text = $this->normalizeWhitespace( $raw );

		return [
			'text'  => $text,
			'image' => $image,
		];
	}

	/**
	 * Render all child nodes of a parent node.
	 */
	private function renderChildren( DOMNode $parent, ?string &$image, int $listDepth ): string {
		$out = '';

		foreach ( $parent->childNodes as $child ) {
			$out .= $this->renderNode( $child, $image, $listDepth );
		}

		return $out;
	}

	/**
	 * Render a single DOM node into Slack mrkdwn.
	 */
	private function renderNode( DOMNode $node, ?string &$image, int $listDepth ): string {
		if ( $node instanceof DOMText ) {
			// Normalize raw newlines/tabs from HTML source formatting while preserving text.
			$value = preg_replace( '/[\r\n\t]+/', ' ', $node->nodeValue ?? '' );

			return $value ?? '';
		}

		if ( ! $node instanceof DOMElement ) {
			return '';
		}

		$tag = strtolower( $node->tagName );

		switch ( $tag ) {
			case 'br':
				return "\n";

			case 'hr':
				return "\n---\n";

			case 'p':
			case 'div':
			case 'section':
			case 'article':
				$inner = $this->renderChildren( $node, $image, $listDepth );
				$inner = trim( $inner );

				return $inner === '' ? '' : $inner . "\n\n";

			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$inner = trim( $this->renderChildren( $node, $image, $listDepth ) );

				return $inner === '' ? '' : '*' . $inner . "*\n\n";

			case 'strong':
			case 'b':
				return $this->wrapInline( $this->renderChildren( $node, $image, $listDepth ), '*' );

			case 'em':
			case 'i':
				return $this->wrapInline( $this->renderChildren( $node, $image, $listDepth ), '_' );

			case 's':
			case 'strike':
			case 'del':
				return $this->wrapInline( $this->renderChildren( $node, $image, $listDepth ), '~' );

			case 'code':
				// If inside <pre>, let <pre> handle fenced block formatting.
				if ( $node->parentNode instanceof DOMElement && strtolower( $node->parentNode->tagName ) === 'pre' ) {
					return $node->textContent ?? '';
				}
				$code = $node->textContent ?? '';

				return $code === '' ? '' : '`' . str_replace( '`', "'", $code ) . '`';

			case 'pre':
				$code = $node->textContent ?? '';
				$code = rtrim( $code, "\r\n" );

				return $code === '' ? '' : "\n```\n" . $code . "\n```\n\n";

			case 'a':
				$href  = trim( $node->getAttribute( 'href' ) );
				$label = trim( $this->renderChildren( $node, $image, $listDepth ) );

				if ( $href === '' || strpos( $href, 'javascript:' ) === 0 ) {
					return $label !== '' ? $label : $href;
				}

				if ( $label === '' || $label === $href ) {
					return '<' . $href . '>';
				}

				$safeLabel = str_replace( [ '|', '<', '>' ], [ '/', '', '' ], $label );

				return '<' . $href . '|' . $safeLabel . '>';

			case 'blockquote':
				$inner = trim( $this->renderChildren( $node, $image, $listDepth ) );
				if ( $inner === '' ) {
					return '';
				}
				$lines  = preg_split( '/\R/', $inner ) ?: [];
				$quoted = array_map( static function ( string $line ): string {
					return '> ' . $line;
				}, $lines );

				return implode( "\n", $quoted ) . "\n\n";

			case 'ul':
			case 'ol':
				$inner = $this->renderListItems( $node, $tag === 'ol', $image, $listDepth + 1 );

				return $listDepth === 0 ? ( $inner !== '' ? $inner . "\n" : '' ) : $inner;

			case 'li':
				return $this->renderChildren( $node, $image, $listDepth );

			case 'img':
				$src = trim( $node->getAttribute( 'src' ) );
				$alt = trim( $node->getAttribute( 'alt' ) );
				if ( $src !== '' && $image === null ) {
					$image = $src;
				}
				if ( $src !== '' && $alt !== '' ) {
					return '<' . $src . '|' . str_replace( '|', '/', $alt ) . '>';
				}

				return $src !== '' ? '<' . $src . '>' : $alt;

			default:
				return $this->renderChildren( $node, $image, $listDepth );
		}
	}

	/**
	 * Render <li> children for ordered or unordered lists.
	 */
	private function renderListItems( DOMElement $list, bool $ordered, ?string &$image, int $depth ): string {
		$lines  = [];
		$index  = 1;
		$indent = str_repeat( '  ', max( 0, $depth - 1 ) );

		foreach ( $list->childNodes as $child ) {
			if ( ! $child instanceof DOMElement || strtolower( $child->tagName ) !== 'li' ) {
				continue;
			}

			$prefix   = $ordered ? ( $index . '. ' ) : '• ';
			$itemText = '';

			foreach ( $child->childNodes as $liChild ) {
				if ( $liChild instanceof DOMElement && in_array( strtolower( $liChild->tagName ), [
						'ul',
						'ol'
					], true ) ) {
					$nested = $this->renderListItems(
						$liChild,
						strtolower( $liChild->tagName ) === 'ol',
						$image,
						$depth + 1
					);
					if ( $nested !== '' ) {
						$itemText .= "\n" . rtrim( $nested, "\n" );
					}
				} else {
					$itemText .= $this->renderNode( $liChild, $image, $depth );
				}
			}

			$itemText = trim( $itemText );
			if ( $itemText !== '' ) {
				$lines[] = $indent . $prefix . $itemText;
				$index ++;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Wrap inline content with Slack mrkdwn delimiters while keeping inner whitespace safe.
	 */
	private function wrapInline( string $content, string $marker ): string {
		if ( trim( $content ) === '' ) {
			return $content;
		}

		// Preserve leading/trailing spaces outside the marker so Slack parses formatting reliably.
		preg_match( '/^(\s*)(.*?)(\s*)$/s', $content, $matches );
		$leading  = $matches[1] ?? '';
		$core     = $matches[2] ?? '';
		$trailing = $matches[3] ?? '';

		if ( $core === '' ) {
			return $content;
		}

		return $leading . $marker . $core . $marker . $trailing;
	}

	/**
	 * Clean up excessive blank lines and trim final mrkdwn output.
	 */
	private function normalizeWhitespace( string $text ): string {
		// Collapse 3+ consecutive newlines into 2.
		$text = preg_replace( "/\n{3,}/", "\n\n", $text ) ?? $text;
		// Clean spaces right before newlines.
		$text = preg_replace( "/[ \t]+\n/", "\n", $text ) ?? $text;

		return trim( $text );
	}
}
