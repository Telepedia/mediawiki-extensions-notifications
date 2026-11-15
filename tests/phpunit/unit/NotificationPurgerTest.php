<?php

namespace Telepedia\Extensions\Beacon\Tests\Unit;

use MediaWiki\Config\HashConfig;
use MediaWiki\Config\ServiceOptions;
use MediaWiki\JobQueue\JobQueueGroup;
use MediaWiki\JobQueue\JobSpecification;
use MediaWiki\User\UserIdentityValue;
use MediaWikiUnitTestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Telepedia\Extensions\Beacon\Jobs\BeaconTrimNotificationsJob;
use Telepedia\Extensions\Beacon\NotificationPurger;
use Telepedia\Extensions\Beacon\NotificationStore;
use Wikimedia\Timestamp\ConvertibleTimestamp;

/**
 * @covers \Telepedia\Extensions\Beacon\NotificationPurger
 */
class NotificationPurgerTest extends MediaWikiUnitTestCase {

	private function newPurger(
		mixed $maxAge,
		mixed $maxPerUser,
		?NotificationStore $store = null,
		?JobQueueGroup $jobQueueGroup = null,
		?LoggerInterface $logger = null
	): NotificationPurger {
		return new NotificationPurger(
			new ServiceOptions( NotificationPurger::CONSTRUCTOR_OPTIONS, new HashConfig( [
				'BeaconMaxNotificationAge' => $maxAge,
				'BeaconMaxNotificationsPerUser' => $maxPerUser,
			] ) ),
			$store ?? $this->createNoOpMock( NotificationStore::class ),
			$jobQueueGroup ?? $this->createNoOpMock( JobQueueGroup::class ),
			$logger ?? new NullLogger()
		);
	}

	public function testExpiredNotificationsAreThoseOlderThanTheMaxAgeInDays(): void {
		ConvertibleTimestamp::setFakeTime( '20261112093000' );

		$store = $this->createMock( NotificationStore::class );
		$store->expects( $this->once() )
			->method( 'deleteOlderThan' )
			->with( '20261111093000', 500 )
			->willReturn( 12 );

		$this->assertSame( 12, $this->newPurger( 1, 2000, $store )->purgeExpired( 500 ) );
	}

	public function testUsersAreTrimmedToTheMaxPerUser(): void {
		$user = new UserIdentityValue( 3, 'Viewer' );

		$store = $this->createMock( NotificationStore::class );
		$store->expects( $this->once() )
			->method( 'deleteBeyondNewest' )
			->with( $user, 2000, 500 )
			->willReturn( 4 );

		$this->assertSame( 4, $this->newPurger( 365, 2000, $store )->trimUser( $user, 500 ) );
	}

	public function testMinusOneTurnsALimitOffWithoutAWarning(): void {
		$logger = $this->createMock( LoggerInterface::class );
		$logger->expects( $this->never() )->method( 'warning' );

		$purger = $this->newPurger( -1, -1, null, null, $logger );

		$this->assertSame( 0, $purger->purgeExpired( 500 ) );
		$this->assertSame( 0, $purger->trimUser( new UserIdentityValue( 3, 'Viewer' ), 500 ) );
		$purger->queueTrim( [ new UserIdentityValue( 3, 'Viewer' ) ] );
	}

	public static function provideUnusableLimits(): array {
		return [
			'zero would delete everything' => [ 0 ],
			'other negative numbers' => [ -5 ],
			'a string' => [ '365' ],
			'null' => [ null ],
		];
	}

	/**
	 * @dataProvider provideUnusableLimits
	 */
	public function testUnusableLimitsDeleteNothingAndWarn( mixed $value ): void {
		$logger = $this->createMock( LoggerInterface::class );
		$logger->expects( $this->exactly( 2 ) )->method( 'warning' );

		$purger = $this->newPurger( $value, $value, null, null, $logger );

		$this->assertSame( 0, $purger->purgeExpired( 500 ) );
		$this->assertSame( 0, $purger->trimUser( new UserIdentityValue( 3, 'Viewer' ), 500 ) );
	}

	public function testQueuesOneTrimJobForTheRecipients(): void {
		$jobQueueGroup = $this->createMock( JobQueueGroup::class );
		$jobQueueGroup->expects( $this->once() )
			->method( 'lazyPush' )
			->with( $this->callback( static function ( JobSpecification $job ) {
				return $job->getType() === BeaconTrimNotificationsJob::JOB_NAME
					&& $job->getParams()['users'] === [ 3, 4 ];
			} ) );

		$this->newPurger( 365, 2000, null, $jobQueueGroup )->queueTrim( [
			new UserIdentityValue( 3, 'Viewer' ),
			new UserIdentityValue( 4, 'Other' ),
		] );
	}

	public function testNoRecipientsQueuesNothing(): void {
		$this->newPurger( 365, 2000 )->queueTrim( [] );
		$this->addToAssertionCount( 1 );
	}
}
