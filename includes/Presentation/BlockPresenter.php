<?php

namespace Telepedia\Extensions\Beacon\Presentation;

use Telepedia\Extensions\Beacon\Domain\NotificationLink;
use Wikimedia\Message\MessageValue;

class BlockPresenter implements NotificationPresenter {

	/**
	 * @param RecipientFormatter $formatter
	 * @param NotificationContext $context
	 * @return RenderedNotification
	 */
	public function present( RecipientFormatter $formatter, NotificationContext $context ): RenderedNotification {
		$action = $context->extra['action'];
		$expiry = $context->extra['expiry'] ?? null;
		$logUrl = $context->extra['logUrl'];

		$key = match ( $action ) {
			'blocked' => $context->extra['sitewide']
				? 'beacon-notification-blocked'
				: 'beacon-notification-blocked-partial',
			'changed' => 'beacon-notification-block-changed',
			'unblocked' => 'beacon-notification-unblocked',
			'unblocked-partly' => 'beacon-notification-unblocked-partly',
		};

		$header = MessageValue::new( $key )->plaintextParams( $context->agent->getName() );
		if ( $action === 'blocked' || $action === 'changed' ) {
			if ( $expiry === null ) {
				$header = MessageValue::new( "$key-indefinitely" )->plaintextParams( $context->agent->getName() );
			} else {
				$header->dateTimeParams( $expiry );
			}
		}

		$unblocked = $action === 'unblocked' || $action === 'unblocked-partly';

		return new RenderedNotification(
			language: $formatter->language,
			header: $formatter->format( $header ),
			url: $logUrl,
			icon: $unblocked ? 'cdxIconUnLock' : 'cdxIconLock',
			body: $context->extra['reason'] ?? null,
			links: [
				new NotificationLink(
					$formatter->format( MessageValue::new( 'beacon-notification-link-log' ) ),
					$logUrl,
					'cdxIconHistory'
				),
			],
		);
	}
}
