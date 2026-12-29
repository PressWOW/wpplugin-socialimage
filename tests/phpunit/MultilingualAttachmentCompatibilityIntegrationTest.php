<?php
/**
 * Multilingual attachment compatibility integration tests.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

final class MultilingualAttachmentCompatibilityIntegrationTest extends PressWOW_SocialImage_Integration_Test_Case {

	/**
	 * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool, 4: bool}>
	 */
	public function attachment_translation_cases(): array {
		return array(
			'generated_image_opted_out'     => array( 'image/jpeg', true, true, true, false ),
			'uploaded_font_opted_out'       => array( 'font/sfnt', false, true, true, false ),
			'ordinary_media_allowed'        => array( 'image/jpeg', false, false, true, true ),
			'ordinary_media_keeps_existing' => array( 'image/jpeg', false, false, false, false ),
		);
	}

	/**
	 * @dataProvider attachment_translation_cases
	 */
	public function test_attachment_translation_filter_classifies_internal_and_user_media(
		string $mime_type,
		bool $mark_generated,
		bool $expected_internal,
		bool $incoming_decision,
		bool $expected_decision
	): void {
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'post_mime_type' => $mime_type,
				'post_title'     => 'Attachment fixture',
				'post_status'    => 'inherit',
			)
		);
		if ( $mark_generated ) {
			update_post_meta( $attachment_id, '_pwsocimg_generated', '1' );
		}

		$post_data = get_post( $attachment_id, ARRAY_A );
		$this->assertIsArray( $post_data );
		$this->assertSame( $expected_internal, pwsocimg_is_internal_attachment( $attachment_id, $post_data ) );
		$this->assertSame(
			$expected_decision,
			apply_filters( 'pwmlang_should_translate_attachment', $incoming_decision, $attachment_id, $post_data )
		);
	}
}
