<?php

namespace Telepedia\Extensions\Beacon\Handlers;

use MediaWiki\Mail\MailAddress;
use MediaWiki\Specials\Hook\EmailUserCompleteHook;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\UserIdentityLookup;
use MediaWiki\User\UserIdentityUtils;
use Telepedia\Extensions\Beacon\NotificationSender;
use Telepedia\Extensions\Beacon\Presentation\NotificationContext;

/**
 * This actually doesn't do much for Telepedia as we have disabled emails due to the OSA
 * but for anyone else this will do fine
 */
class EmailUserHandler implements EmailUserCompleteHook {

	public function __construct(
		private readonly TitleFactory $titleFactory,
		private readonly UserIdentityLookup $userIdentityLookup,
		private readonly UserIdentityUtils $userIdentityUtils,
		private readonly NotificationSender $sender,
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function onEmailUserComplete( $to, $from, $subject, $text ): void {
		$this->notify( $to, $from );
	}

	/**
	 * @param MailAddress $to the recipient, whose name is their username
	 * @param MailAddress $from the sender, whose name is their username
	 * @return bool whether a notification was sent
	 */
	public function notify( MailAddress $to, MailAddress $from ): bool {
		$recipient = $this->userIdentityLookup->getUserIdentityByName( $to->name );
		$sender = $this->userIdentityLookup->getUserIdentityByName( $from->name );

		if (
			!$recipient || !$sender ||
			$recipient->equals( $sender ) ||
			!$this->userIdentityUtils->isNamed( $recipient )
		) {
			return false;
		}

		return $this->sender->send( 'email-user', [ $recipient ], new NotificationContext(
			agent: $sender,
			extra: [
				'url' => $this->titleFactory->makeTitle( NS_USER, $sender->getName() )->getFullURL(),
			],
		) ) > 0;
	}
}
