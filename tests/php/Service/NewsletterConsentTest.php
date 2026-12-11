<?php

declare(strict_types=1);

namespace SilverShop\Newsletter\Tests\Service;

use SilverShop\Newsletter\Model\NewsletterSubscription;
use SilverShop\Newsletter\Service\NewsletterConsent;
use SilverStripe\Dev\SapphireTest;

class NewsletterConsentTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testHasReturnsTrueForConsentingSubscriber(): void
    {
        $subscription = NewsletterSubscription::create();
        $subscription->Email = 'yes@example.com';
        $subscription->confirm();
        $subscription->write();

        $this->assertTrue(NewsletterConsent::has('yes@example.com'));
        $this->assertTrue(NewsletterConsent::has('YES@EXAMPLE.COM'), 'Lookup is case-insensitive');
        $this->assertInstanceOf(NewsletterSubscription::class, NewsletterConsent::subscription('yes@example.com'));
    }

    public function testHasReturnsFalseForNonConsenting(): void
    {
        $pending = NewsletterSubscription::create();
        $pending->Email = 'pending@example.com';
        $pending->Status = NewsletterSubscription::STATUS_PENDING;
        $pending->write();

        $unsub = NewsletterSubscription::create();
        $unsub->Email = 'left@example.com';
        $unsub->confirm();
        $unsub->markUnsubscribed();
        $unsub->write();

        $this->assertFalse(NewsletterConsent::has('pending@example.com'));
        $this->assertFalse(NewsletterConsent::has('left@example.com'));
        $this->assertFalse(NewsletterConsent::has('unknown@example.com'));
        $this->assertFalse(NewsletterConsent::has(''));
    }

    public function testSuppressedOnlyWhenTheAddressAskedToStop(): void
    {
        $stops = [
            'left@example.com' => 'unsubscribe',
            'bounce@example.com' => NewsletterSubscription::STATUS_BOUNCED,
            'cleaned@example.com' => NewsletterSubscription::STATUS_CLEANED,
        ];
        foreach ($stops as $email => $how) {
            $subscription = NewsletterSubscription::create();
            $subscription->Email = $email;
            $subscription->confirm();
            if ($how === 'unsubscribe') {
                $subscription->markUnsubscribed();
            } else {
                $subscription->Status = $how;
            }
            $subscription->write();
            $this->assertTrue(NewsletterConsent::suppressed($email), $email);
        }
        $this->assertTrue(NewsletterConsent::suppressed(' LEFT@example.com '), 'Lookup is case-insensitive');

        $pending = NewsletterSubscription::create();
        $pending->Email = 'pending@example.com';
        $pending->Status = NewsletterSubscription::STATUS_PENDING;
        $pending->write();
        $this->assertFalse(NewsletterConsent::suppressed('pending@example.com'), 'Never confirmed is not a stop');
        $this->assertFalse(NewsletterConsent::suppressed('unknown@example.com'));
        $this->assertFalse(NewsletterConsent::suppressed(''));
    }

    public function testNotSuppressedWhileSubscribedInAnotherLanguage(): void
    {
        $left = NewsletterSubscription::create();
        $left->Email = 'two@example.com';
        $left->Locale = 'en_US';
        $left->confirm();
        $left->markUnsubscribed();
        $left->write();

        $active = NewsletterSubscription::create();
        $active->Email = 'two@example.com';
        $active->Locale = 'nl_NL';
        $active->confirm();
        $active->write();

        $this->assertFalse(NewsletterConsent::suppressed('two@example.com'));
    }
}
