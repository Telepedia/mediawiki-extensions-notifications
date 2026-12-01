<?php

namespace Telepedia\Extensions\Beacon\Presentation;

use Wikimedia\Message\MessageValue;

class EmailUserPresenter implements NotificationPresenter {

	/**
	 * @param RecipientFormatter $formatter
	 * @param NotificationContext $context
	 * @return RenderedNotification
	 */
	public function present( RecipientFormatter $formatter, NotificationContext $context ): RenderedNotification {
		return new RenderedNotification(
			language: $formatter->language,
			header: $formatter->format(
				MessageValue::new( 'beacon-notification-email-user' )->plaintextParams( $context->agent->getName() )
			),
			url: $context->extra['url'],
			icon: 'cdxIconMessage',
		);
	}
}
