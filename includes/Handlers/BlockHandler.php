<?php

namespace Telepedia\Extensions\Beacon\Handlers;

use MediaWiki\Block\DatabaseBlock;
use MediaWiki\Block\DatabaseBlockStore;
use MediaWiki\CommentFormatter\CommentFormatter;
use MediaWiki\Parser\Sanitizer;
use MediaWiki\Specials\Hook\BlockIpCompleteHook;
use MediaWiki\Specials\Hook\UnblockUserCompleteHook;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\UserIdentity;
use MediaWiki\User\UserIdentityUtils;
use Telepedia\Extensions\Beacon\NotificationSender;
use Telepedia\Extensions\Beacon\Presentation\NotificationContext;
use Wikimedia\Timestamp\TimestampFormat;

class BlockHandler implements BlockIpCompleteHook, UnblockUserCompleteHook {

	public function __construct(
		private readonly TitleFactory $titleFactory,
		private readonly UserIdentityUtils $userIdentityUtils,
		private readonly CommentFormatter $commentFormatter,
		private readonly DatabaseBlockStore $blockStore,
		private readonly NotificationSender $sender,
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function onBlockIpComplete( $block, $user, $priorBlock ): void {
		$this->notifyBlocked( $block, $user, $priorBlock !== null );
	}

	/**
	 * @inheritDoc
	 */
	public function onUnblockUserComplete( $block, $user ): void {
		$this->notifyUnblocked( $block, $user );
	}

	/**
	 * @param DatabaseBlock $block the block that was placed or changed
	 * @param UserIdentity $performer who placed it
	 * @param bool $changed whether an existing block was changed rather than a new one placed
	 * @return bool whether a notification was sent
	 */
	public function notifyBlocked( DatabaseBlock $block, UserIdentity $performer, bool $changed ): bool {
		$target = $this->getTarget( $block, $performer );
		if ( !$target ) {
			return false;
		}

		$reason = Sanitizer::stripAllTags( $this->commentFormatter->format( $block->getReasonComment()->text ) );

		return $this->sender->send( 'blocked', [ $target ], new NotificationContext(
			agent: $performer,
			extra: [
				'action' => $changed ? 'changed' : 'blocked',
				'sitewide' => $block->isSitewide(),
				'expiry' => $block->isIndefinite()
					? null
					: wfTimestamp( TimestampFormat::MW, $block->getExpiry() ),
				'reason' => $reason !== '' ? $reason : null,
				'logUrl' => $this->getLogUrl( $target ),
			],
		) ) > 0;
	}

	/**
	 * @param DatabaseBlock $block the block that was removed
	 * @param UserIdentity $performer who removed it
	 * @return bool whether a notification was sent
	 */
	public function notifyUnblocked( DatabaseBlock $block, UserIdentity $performer ): bool {
		$target = $this->getTarget( $block, $performer );
		if ( !$target ) {
			return false;
		}

		$stillBlocked = (bool)$this->blockStore->newListFromTarget(
			$target, null, true, DatabaseBlockStore::AUTO_NONE
		);

		return $this->sender->send( 'blocked', [ $target ], new NotificationContext(
			agent: $performer,
			extra: [
				'action' => $stillBlocked ? 'unblocked-partly' : 'unblocked',
				'logUrl' => $this->getLogUrl( $target ),
			],
		) ) > 0;
	}

	/**
	 * @param DatabaseBlock $block
	 * @param UserIdentity $performer
	 * @return UserIdentity|null the account to notify, or null if nobody should be notified
	 */
	private function getTarget( DatabaseBlock $block, UserIdentity $performer ): ?UserIdentity {
		$target = $block->getTargetUserIdentity();

		// non-named users don't get notifications. Suppressed blocks hide the
		// performer so we can't send a notification for that either, and admins can
		// block themselves, so will already know the block is there, no point wasting time sending them
		// a notif
		if (
			!$target ||
			!$this->userIdentityUtils->isNamed( $target ) ||
			$block->getHideName() ||
			$target->equals( $performer )
		) {
			return null;
		}

		return $target;
	}

	/**
	 * @param UserIdentity $target
	 * @return string the block log for the user
	 */
	private function getLogUrl( UserIdentity $target ): string {
		return $this->titleFactory->makeTitle( NS_SPECIAL, 'Log/block' )->getFullURL( [
			'page' => $this->titleFactory->makeTitle( NS_USER, $target->getName() )->getPrefixedText(),
		] );
	}
}
