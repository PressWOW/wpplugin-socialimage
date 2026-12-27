<?php
/**
 * Shared real-provider behavior fixture contract.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

interface PWSOCIMG_Provider_Behavior_Fixture {
	public function set_up(): void;

	public function provider_name(): string;

	public function selected_provider_is_active(): bool;

	public function other_provider_is_active(): bool;

	/** @return array<string, int> */
	public function translations( int $attachment_id ): array;

	public function observed( int $attachment_id ): bool;

	public function recheck_internal_attachment( int $attachment_id ): void;
}
