<?php

namespace Telepedia\Extensions\Beacon\Presentation;

use MediaWiki\User\UserIdentity;
use Wikimedia\Message\ITextFormatter;
use Wikimedia\Message\MessageValue;

readonly class RecipientFormatter {

	/**
	 * @param string $language the recipient's language code
	 * @param ITextFormatter $formatter formats messages in that language
	 * @param UserIdentity|null $recipient who the notification is for, e.g. for GENDER
	 */
	public function __construct(
		public string $language,
		private ITextFormatter $formatter,
		public ?UserIdentity $recipient = null,
	) {
	}

	public function format( MessageValue $message ): string {
		return $this->formatter->format( $message );
	}
}
