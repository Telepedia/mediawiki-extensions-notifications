<?php

namespace Telepedia\Extensions\Beacon\Handlers;

use MediaWiki\CommentFormatter\CommentFormatter;
use MediaWiki\Language\MessageCache;
use MediaWiki\Parser\Sanitizer;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\Hook\UserGroupsChangedHook;
use MediaWiki\User\UserIdentity;
use MediaWiki\User\UserIdentityUtils;
use Telepedia\Extensions\Beacon\NotificationSender;
use Telepedia\Extensions\Beacon\Presentation\NotificationContext;

class UserRightsHandler implements UserGroupsChangedHook {

	public function __construct(
		private readonly TitleFactory $titleFactory,
		private readonly UserIdentityUtils $userIdentityUtils,
		private readonly CommentFormatter $commentFormatter,
		private readonly MessageCache $messageCache,
		private readonly NotificationSender $sender,
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function onUserGroupsChanged( $user, $added, $removed, $performer, $reason, $oldUGMs, $newUGMs ): void {
		$this->notify( $user, $added, $removed, $performer ?: null, $reason ?: '', $oldUGMs );
	}

	/**
	 * @param UserIdentity $user whose groups changed
	 * @param array $added groups added, which includes groups whose expiry changed
	 * @param array $removed groups removed
	 * @param UserIdentity|null $performer who made the change, or null for autopromotion
	 * @param string $reason the reason given (as wikitext)
	 * @param array $oldUGMs the memberships before the change, keyed by group
	 * @return bool whether a notification was sent
	 */
	public function notify(
		UserIdentity $user,
		array $added,
		array $removed,
		?UserIdentity $performer,
		string $reason,
		array $oldUGMs
	): bool {
		// we ignore autopromotion since it happens in the background
		if ( !$performer || $performer->equals( $user ) || !$this->userIdentityUtils->isNamed( $user ) ) {
			return false;
		}

		$expiryChanged = array_values(
			array_filter( $added, static fn ( string $group ) => isset( $oldUGMs[$group] ) )
		);
		$added = array_values( array_diff( $added, $expiryChanged ) );
		$removed = array_values( $removed );

		if ( !$added && !$removed && !$expiryChanged ) {
			return false;
		}

		$reason = Sanitizer::stripAllTags( $this->commentFormatter->format( $reason ) );
		$userPage = $this->titleFactory->makeTitle( NS_USER, $user->getName() );

		return $this->sender->send( 'user-rights', [ $user ], new NotificationContext(
			agent: $performer,
			extra: [
				'added' => $this->describeGroups( $added ),
				'removed' => $this->describeGroups( $removed ),
				'expiryChanged' => $this->describeGroups( $expiryChanged ),
				'reason' => $reason !== '' ? $reason : null,
				'url' => $this->titleFactory->makeTitle( NS_SPECIAL, 'ListGroupRights' )->getFullURL(),
				'logUrl' => $this->titleFactory->makeTitle( NS_SPECIAL, 'Log/rights' )
					->getFullURL( [ 'page' => $userPage->getPrefixedText() ] ),
			],
		) ) > 0;
	}

	/**
	 * The presenter shows each group by its "group-<name>-member" message in the recipient's language,
	 * but a wiki can make groups without one so we show by name instead
	 * @param array $groups
	 * @return array group name => (bool) whether it has a member message
	 */
	private function describeGroups( array $groups ): array {
		$described = [];
		foreach ( $groups as $group ) {
			$described[$group] = $this->messageCache->get( "group-$group-member" ) !== false;
		}
		return $described;
	}
}
