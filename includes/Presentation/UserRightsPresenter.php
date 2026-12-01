<?php

namespace Telepedia\Extensions\Beacon\Presentation;

use MediaWiki\User\UserIdentity;
use Telepedia\Extensions\Beacon\Domain\NotificationLink;
use Wikimedia\Message\MessageValue;

class UserRightsPresenter implements NotificationPresenter {

	/**
	 * @param RecipientFormatter $formatter
	 * @param NotificationContext $context
	 * @return RenderedNotification
	 */
	public function present( RecipientFormatter $formatter, NotificationContext $context ): RenderedNotification {
		$agent = $context->agent->getName();
		$recipient = $formatter->recipient;
		$added = $this->groupList( $context->extra['added'], $recipient );
		$removed = $this->groupList( $context->extra['removed'], $recipient );

		if ( $added && $removed ) {
			$header = MessageValue::new( 'beacon-notification-user-rights-added-and-removed' )
				->plaintextParams( $agent )->commaListParams( $added )->commaListParams( $removed );
		} elseif ( $added ) {
			$header = MessageValue::new( 'beacon-notification-user-rights-added' )
				->plaintextParams( $agent )->commaListParams( $added );
		} elseif ( $removed ) {
			$header = MessageValue::new( 'beacon-notification-user-rights-removed' )
				->plaintextParams( $agent )->commaListParams( $removed );
		} else {
			$header = MessageValue::new( 'beacon-notification-user-rights-expiry-changed' )
				->plaintextParams( $agent )
				->commaListParams( $this->groupList( $context->extra['expiryChanged'], $recipient ) );
		}

		return new RenderedNotification(
			language: $formatter->language,
			header: $formatter->format( $header ),
			url: $context->extra['url'],
			icon: 'cdxIconUserGroup',
			body: $context->extra['reason'] ?? null,
			links: [
				new NotificationLink(
					$formatter->format( MessageValue::new( 'beacon-notification-link-log' ) ),
					$context->extra['logUrl'],
					'cdxIconHistory'
				),
			],
		);
	}

	/**
	 * @param array $groups group name => whether it has a "group-<name>-member" message
	 * @param UserIdentity|null $recipient for GENDER in the member messages
	 * @return array each group's member message, or its name if it has none
	 */
	private function groupList( array $groups, ?UserIdentity $recipient ): array {
		$list = [];
		foreach ( $groups as $group => $hasMessage ) {
			$list[] = $hasMessage
				? MessageValue::new( "group-$group-member" )->plaintextParams( $recipient?->getName() ?? '' )
				: $group;
		}
		return $list;
	}
}
