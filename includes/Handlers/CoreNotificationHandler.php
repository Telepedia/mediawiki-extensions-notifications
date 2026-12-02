<?php

namespace Telepedia\Extensions\Beacon\Handlers;

use MediaWiki\Logger\LoggerFactory;
use MediaWiki\Notification\AgentAware;
use MediaWiki\Notification\Notification;
use MediaWiki\Notification\NotificationHandler;
use MediaWiki\Notification\RecipientSet;
use MediaWiki\Notification\TitleAware;
use MediaWiki\Title\TitleFactory;
use Psr\Log\LoggerInterface;
use Telepedia\Extensions\Beacon\NotificationSender;
use Telepedia\Extensions\Beacon\NotificationTypeRegistry;
use Telepedia\Extensions\Beacon\Presentation\NotificationContext;

class CoreNotificationHandler implements NotificationHandler {

	private readonly LoggerInterface $logger;

	/**
	 * @param NotificationTypeRegistry $types
	 * @param NotificationSender $sender
	 * @param TitleFactory $titleFactory
	 * @param LoggerInterface|null $logger (defaults to Beacon channel)
	 */
	public function __construct(
		private readonly NotificationTypeRegistry $types,
		private readonly NotificationSender $sender,
		private readonly TitleFactory $titleFactory,
		?LoggerInterface $logger = null,
	) {
		$this->logger = $logger ?? LoggerFactory::getInstance( 'Beacon' );
	}

	/**
	 * @inheritDoc
	 */
	public function notify( Notification $notification, RecipientSet $recipients ): void {
		$type = $notification->getType();
		if ( !$this->types->has( $type ) ) {
			$this->logger->debug( 'Ignoring notification of type {type} because it is not registered with Beacon', [
				'type' => $type,
			] );
			return;
		}

		$this->sender->send( $type, $recipients->getRecipients(), new NotificationContext(
			agent: $notification instanceof AgentAware ? $notification->getAgent() : null,
			title: $notification instanceof TitleAware
				? $this->titleFactory->newFromPageIdentity( $notification->getTitle() )
				: null,
			extra: $notification->getProperties(),
		) );
	}
}
