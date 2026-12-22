import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { Notice, PanelBody, TextControl } from '@wordpress/components';
import './editor.scss';

/**
 * Editor placeholder + sidebar controls for the narration scope.
 *
 * @param {Object}                       props               Block props.
 * @param {Object}                       props.attributes    Block attributes.
 * @param {(attributes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element} Element to render.
 */
export default function Edit( { attributes, setAttributes } ) {
	const { include, exclude } = attributes;

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Narrated content', 'circleone-puhuri' ) }
				>
					<TextControl
						label={ __( 'Include', 'circleone-puhuri' ) }
						help={
							<>
								{ __(
									'Comma-separated CSS selectors (e.g. .article, main). Empty = whole content.',
									'circleone-puhuri'
								) }
								<br />
								{ __(
									'Allowed: tag, .class and #id selectors, :not(.class), the child combinator > and at most two descendant combinators (a space) in one selector, e.g. .article .body p. Other selectors read nothing.',
									'circleone-puhuri'
								) }
							</>
						}
						value={ include }
						onChange={ ( value ) =>
							setAttributes( { include: value } )
						}
					/>
					<TextControl
						label={ __( 'Exclude', 'circleone-puhuri' ) }
						help={ __(
							'Comma-separated CSS classes that are not narrated (e.g. ads).',
							'circleone-puhuri'
						) }
						value={ exclude }
						onChange={ ( value ) =>
							setAttributes( { exclude: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				{ /* Strict false: if the flag never got injected, stay quiet rather than false-alarm. */ }
				{ window.puhuriApiKeyConfigured === false && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'PUHURI_API_KEY is missing from wp-config.php. Visitors will not see the button.',
							'circleone-puhuri'
						) }
					</Notice>
				) }
				<button
					type="button"
					className="puhuri-listen__button"
					disabled
				>
					<span
						className="puhuri-icon puhuri-icon--play puhuri-listen__button-icon"
						aria-hidden="true"
					/>
					{ __( 'Listen to the article', 'circleone-puhuri' ) }
				</button>
			</div>
		</>
	);
}
