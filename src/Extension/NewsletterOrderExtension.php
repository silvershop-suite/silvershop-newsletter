<?php

declare(strict_types=1);

namespace SilverShop\Newsletter\Extension;

use SilverShop\Newsletter\Service\NewsletterService;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Extension;
use SilverStripe\Core\Injector\Injector;

/**
 * Subscribes the order's email when the order is placed and the customer opted in at checkout. Uses the order's
 * `onPlaceOrder` extend hook (core's OrderProcessor fires it mid-placement). The opt-in comes from:
 *
 *  - the one-page checkout: the checkbox POST value of the submitting request, which is still the registered
 *    HTTPRequest when that request places the order;
 *  - the stepped checkout: `NewsletterOptIn` on the order, saved by the step that shows the opt-in
 *    ({@link \SilverShop\Newsletter\Checkout\NewsletterOptInCheckoutComponent}), so it holds whichever request
 *    places the order.
 *
 * Only attached when silvershop/core is installed (guarded in the module's _config.php). Guests go through the
 * normal double-opt-in; a logged-in member is auto-confirmed per NewsletterService config.
 *
 * Slice 3 ecommerce hook point: when a remote provider that supportsEcommerce() is active, this is where an
 * order/customer push would be enqueued. No shipped ESP adapter needs it yet, so it is left as the seam.
 */
class NewsletterOrderExtension extends Extension
{
    private static array $db = [
        'NewsletterOptIn' => 'Boolean',
    ];

    public function onPlaceOrder(): void
    {
        $order = $this->getOwner();
        if (!$order->getField('NewsletterOptIn') && !$this->optedInOnRequest()) {
            return;
        }

        $email = (string) $order->getLatestEmail();
        if ($email === '') {
            return;
        }

        $member = $order->Member();
        NewsletterService::create()->subscribe($email, [
            'Source' => 'checkout',
            'FirstName' => (string) $order->FirstName,
            'Surname' => (string) $order->Surname,
            'Member' => ($member && $member->exists()) ? $member : null,
        ]);
    }

    /**
     * Whether the submitting request carries the one-page checkout's ticked checkbox. Read from the registered
     * HTTPRequest service rather than Controller::curr(): on CLI / queued-job order placement no request is
     * registered, so this is false (mirrors Director::currentRequest(), and avoids incidentally constructing an empty
     * singleton). Controller::has_curr() was removed in SilverStripe 6.
     */
    private function optedInOnRequest(): bool
    {
        $injector = Injector::inst();
        $request = $injector->has(HTTPRequest::class) ? $injector->get(HTTPRequest::class) : null;

        return $request instanceof HTTPRequest && (bool) $request->postVar('SubscribeNewsletter');
    }
}
