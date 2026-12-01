<?php

namespace Telepedia\Extensions\Beacon\Handlers;

use MediaWiki\CommentFormatter\CommentFormatter;
use MediaWiki\DomainEvent\DomainEventIngress;
use MediaWiki\Page\Event\PageLatestRevisionChangedEvent;
use MediaWiki\Page\Event\PageLatestRevisionChangedListener;
use MediaWiki\Parser\Sanitizer;
use MediaWiki\Permissions\PermissionManager;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\UserIdentity;
use MediaWiki\User\UserIdentityLookup;
use MediaWiki\User\UserIdentityUtils;
use Telepedia\Extensions\Beacon\NotificationSender;
use Telepedia\Extensions\Beacon\Presentation\NotificationContext;

class UserTalkEditHandler extends DomainEventIngress implements PageLatestRevisionChangedListener {

	public function __construct(
		private readonly TitleFactory $titleFactory,
		private readonly UserIdentityLookup $userIdentityLookup,
		private readonly UserIdentityUtils $userIdentityUtils,
		private readonly PermissionManager $permissionManager,
		private readonly CommentFormatter $commentFormatter,
		private readonly NotificationSender $sender,
	) {
	}

	public function handlePageLatestRevisionChangedEvent( PageLatestRevisionChangedEvent $event ): void {
		$editResult = $event->getEditResult();

		// RevertHandler::class will pick up reverts, so we skip them here for obvious reasons
		if ( $editResult === null || $editResult->isNullEdit() || $editResult->isRevert() ) {
			return;
		}

		$this->notify( $event->getLatestRevisionAfter(), $event->getAuthor() );
	}

	/**
	 * @param RevisionRecord $revision the revision the edit created
	 * @param UserIdentity $author who made the edit
	 * @return bool whether a notification was sent
	 */
	public function notify( RevisionRecord $revision, UserIdentity $author ): bool {
		$title = $this->titleFactory->newFromPageIdentity( $revision->getPage() );
		if ( $title->getNamespace() !== NS_USER_TALK || $title->isSubpage() ) {
			return false;
		}

		$owner = $this->userIdentityLookup->getUserIdentityByName( $title->getText() );

		if ( !$owner || !$this->userIdentityUtils->isNamed( $owner ) || $owner->equals( $author ) ) {
			return false;
		}

		if ( $revision->isMinor() && $this->permissionManager->userHasRight( $author, 'nominornewtalk' ) ) {
			return false;
		}

		[ $section, $summary ] = $this->splitSummary( $revision->getComment()?->text ?? '' );

		$diffUrl = $title->getFullURL( [ 'diff' => $revision->getId() ] );

		return $this->sender->send( 'edited-talk-page', [ $owner ], new NotificationContext(
			agent: $author,
			title: $title,
			extra: [
				'section' => $section,
				'summary' => $summary,
				'diffUrl' => $diffUrl,
				'url' => $section !== null ? $title->createFragmentTarget( $section )->getFullURL() : $diffUrl,
			],
		) ) > 0;
	}

	/**
	 * Split an edit summary into the section it was made in and the rest as plain text
	 * This relies on section edits being /* section (*)/ format obviously
	 * @param string $summary the edit summary as wikitext
	 * @return array the section name and the rest of the summary
	 */
	private function splitSummary( string $summary ): array {
		$section = null;
		if ( preg_match( '/^\s*\/\*\s*(.*?)\s*\*\/\s*(.*)$/s', $summary, $matches ) ) {
			$section = $matches[1] !== '' ? Sanitizer::stripAllTags( $matches[1] ) : null;
			$summary = $matches[2];
		}

		$summary = Sanitizer::stripAllTags( $this->commentFormatter->format( $summary ) );

		return [ $section, $summary !== '' ? $summary : null ];
	}
}
