<?php
/**
 * Deep links into the Google Search Console Performance report.
 *
 * All URL building lives here so the format can be corrected in one place.
 *
 * Parameters used (Search Console web UI, not a documented API):
 *   resource_id  property, e.g. sc-domain:aptrubber.com or https://example.com/
 *   start_date   YYYYMMDD (custom range, inclusive)
 *   end_date     YYYYMMDD (inclusive)
 *   breakdown    query | page | country | device  (which tab of the table opens)
 *   query        "*text" = queries containing text
 *   page         "*url"  = pages whose URL contains url
 *   country      ISO alpha-3, lower case (e.g. vnm)
 *   device       DESKTOP | MOBILE | TABLET
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds GSC performance URLs for a period.
 */
class MME_SEO_GSC_Link {

	const BASE = 'https://search.google.com/search-console/performance/search-analytics';

	/**
	 * Build a URL.
	 *
	 * @param string $property  GSC property.
	 * @param string $start     YYYY-MM-DD.
	 * @param string $end       YYYY-MM-DD.
	 * @param string $breakdown query|page|country|device|'' .
	 * @param array  $filters   Optional: query, page, country, device.
	 * @return string Empty when there is no property.
	 */
	public static function url( $property, $start, $end, $breakdown = '', array $filters = array() ) {
		if ( ! is_string( $property ) || '' === $property ) {
			return '';
		}
		$args = array(
			'resource_id' => $property,
			'start_date'  => str_replace( '-', '', $start ),
			'end_date'    => str_replace( '-', '', $end ),
		);
		if ( in_array( $breakdown, array( 'query', 'page', 'country', 'device' ), true ) ) {
			$args['breakdown'] = $breakdown;
		}
		if ( isset( $filters['query'] ) && '' !== $filters['query'] ) {
			$args['query'] = '*' . $filters['query'];
		}
		if ( isset( $filters['page'] ) && '' !== $filters['page'] ) {
			$args['page'] = '*' . $filters['page'];
		}
		if ( isset( $filters['country'] ) && '' !== $filters['country'] ) {
			$args['country'] = strtolower( $filters['country'] );
		}
		if ( isset( $filters['device'] ) && '' !== $filters['device'] ) {
			$args['device'] = strtoupper( $filters['device'] );
		}
		// rawurlencode keeps ":" "/" "*" safely encoded; GSC decodes them.
		return self::BASE . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * URL for a period row (property from the report).
	 *
	 * @param array  $row       Period row with 'report'.
	 * @param string $breakdown Breakdown.
	 * @param array  $filters   Filters.
	 * @return string
	 */
	public static function for_period( array $row, $breakdown = '', array $filters = array() ) {
		$property = isset( $row['report']['gsc_property'] ) ? $row['report']['gsc_property'] : '';
		list( $start, $end ) = MME_SEO_Periods::date_range( $row );
		return self::url( $property, $start, $end, $breakdown, $filters );
	}
}
