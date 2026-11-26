<?php
/**
 * Product XML Feeds for WooCommerce - v2 XML writer for channels with item attributes and nested paths (Ceneo).
 *
 * Field definitions may say where their value goes:
 * - 'xml_attr' => true (or an attribute name): an attribute of the item element, <o id="12" price="9.90">.
 * - 'xml_path' => "imgs/main@url": nested element with the value in an attribute, <imgs><main url="..."/></imgs>.
 * - 'xml_path' => "attrs/a[name=Marka]": nested element with a fixed attribute and the value as text,
 *   <attrs><a name="Marka">...</a></attrs>.
 * - 'xml_path' => "desc": the element name differs from the field name.
 * List values repeat the last element (<i url="..."/> per image). Everything else is written like the base XML writer.
 *
 * Loaded by Alg_WC_PXF_Channels::writer_class() through the alg_wc_pxf_writer_class filter, after the engine.
 *
 * @version 4.1.0
 * @since   4.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_PXF_Writer_XML_Shaped' ) && class_exists( 'Alg_WC_PXF_Writer_XML' ) ) :

class Alg_WC_PXF_Writer_XML_Shaped extends Alg_WC_PXF_Writer_XML {

	/**
	 * render_item.
	 *
	 * @version 4.1.0
	 * @since   4.1.0
	 *
	 * @param   array $item Item (flat: field => value, as the mapper made it).
	 * @return  string
	 */
	protected function render_item( array $item ) {
		$attrs = '';
		$tree  = array();
		foreach ( $item as $name => $value ) {
			$def = $this->field_def( $name );
			if ( ! empty( $def['xml_attr'] ) ) {
				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$attr   = is_string( $def['xml_attr'] ) ? $def['xml_attr'] : (string) $name;
					$attrs .= ' ' . self::name( $attr ) . '="' . self::xml_text( $value ) . '"';
				}
				continue;
			}
			if ( empty( $def['xml_path'] ) || ! is_string( $def['xml_path'] ) ) {
				$tree[ $name ] = $value;
				continue;
			}
			self::place( $tree, $def['xml_path'], $value );
		}
		$out = parent::render_item( $tree );
		if ( '' === $attrs ) {
			return $out;
		}
		$spec = $this->spec();
		$tag  = self::name( $spec['item'] );
		$open = '<' . $tag . '>';
		$pos  = strpos( $out, $open );
		return ( false === $pos ? $out : substr_replace( $out, '<' . $tag . $attrs . '>', $pos, strlen( $open ) ) );
	}

	/**
	 * place: puts a value into the item tree at an xml_path.
	 *
	 * @version 4.1.0
	 * @since   4.1.0
	 *
	 * @param   array  $tree  Item tree (element => value, the shape Alg_WC_PXF_Writer_XML::node() writes).
	 * @param   string $path  Path such as "imgs/main@url" or "attrs/a[name=Marka]".
	 * @param   mixed  $value Value (string, or a list of strings).
	 */
	protected static function place( array &$tree, $path, $value ) {
		$parts = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
		$leaf  = (string) array_pop( $parts );
		if ( ! preg_match( '/^([^\[@]+)(?:\[([^=\]]+)=([^\]]*)\])?(?:@(.+))?$/', $leaf, $m ) ) {
			return;
		}
		$element = $m[1];
		$fixed   = ( isset( $m[2] ) && '' !== $m[2] ) ? array( '@' . $m[2] => $m[3] ) : array();
		$attr    = isset( $m[4] ) ? $m[4] : '';
		$values  = ( is_array( $value ) && self::is_list( $value ) ) ? $value : array( $value );

		$node = &$tree;
		foreach ( $parts as $part ) {
			if ( ! isset( $node[ $part ] ) || ! is_array( $node[ $part ] ) ) {
				$node[ $part ] = array();
			}
			$node = &$node[ $part ];
		}
		foreach ( $values as $one ) {
			if ( is_array( $one ) ) {
				$entry = $fixed + $one;
			} elseif ( ! is_scalar( $one ) || '' === trim( (string) $one ) ) {
				continue;
			} elseif ( '' !== $attr ) {
				$entry = $fixed + array( '@' . $attr => (string) $one );
			} elseif ( $fixed ) {
				$entry = $fixed + array( '#text' => (string) $one );
			} else {
				$entry = (string) $one;
			}
			if ( ! isset( $node[ $element ] ) || ! is_array( $node[ $element ] ) ) {
				$node[ $element ] = array();
			}
			$node[ $element ][] = $entry;
		}
		unset( $node );
	}

}

endif;
