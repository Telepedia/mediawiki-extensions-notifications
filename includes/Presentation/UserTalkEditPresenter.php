<?php

namespace Telepedia\Extensions\Beacon\Presentation;

use Telepedia\Extensions\Beacon\Domain\NotificationLink;
use Wikimedia\Message\MessageValue;

class UserTalkEditPresenter implements NotificationPresenter {

	/**
	 * @param RecipientFormatter $formatter
	 * @param NotificationContext $context
	 * @return RenderedNotification
	 */
	public function present( RecipientFormatter $formatter, NotificationContext $context ): RenderedNotification {
		$section = $context->extra['section'] ?? null;

		$header = $section !== null
			? MessageValue::new( 'beacon-notification-edited-talk-page-section' )
				->plaintextParams( $context->agent->getName(), $section )
			: MessageValue::new( 'beacon-notification-edited-talk-page' )
				->plaintextParams( $context->agent->getName() );

		return new RenderedNotification(
			language: $formatter->language,
			header: $formatter->format( $header ),
			url: $context->extra['url'],
			icon: 'cdxIconUserTalk',
			body: $context->extra['summary'] ?? null,
			links: [
				new NotificationLink(
					$formatter->format( MessageValue::new( 'beacon-notification-link-view-changes' ) ),
					$context->extra['diffUrl'],
					'cdxIconDiffs'
				),
			],
		);
	}
}
