<?php
/**
 * Front-end render for the Puhuri listen block.
 *
 * @see https://github.com/WordPress/gutenberg/blob/trunk/docs/reference-guides/block-api/block-metadata.md#render
 */

if ( '' === puhuri_api_key() ) {
	return; // Misconfiguration is visible to staff in the editor, never to visitors.
}
?>
<div
	<?php echo get_block_wrapper_attributes(); ?>
	data-post-id="<?php echo esc_attr( get_the_ID() ); ?>"
	data-endpoint="<?php echo esc_url( rest_url( 'puhuri/v1/audio' ) ); ?>"
>
	<button type="button" class="puhuri-listen__button">
		<span class="puhuri-icon puhuri-icon--play puhuri-listen__button-icon" aria-hidden="true"></span>
		<?php esc_html_e( 'Listen to the article', 'circleone-puhuri' ); ?>
	</button>
</div>
