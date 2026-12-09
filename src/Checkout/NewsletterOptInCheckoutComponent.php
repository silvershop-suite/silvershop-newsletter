<?php

declare(strict_types=1);

namespace SilverShop\Newsletter\Checkout;

use SilverShop\Checkout\Component\CheckoutComponent;
use SilverShop\Model\Order;
use SilverShop\Newsletter\Extension\NewsletterCheckoutExtension;
use SilverShop\Newsletter\Service\NewsletterService;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;

// silvershop/core is a soft dependency: without it this class stays undeclared, because a flush loads every class
// and would fail on the missing parent.
if (!class_exists(CheckoutComponent::class)) {
    return;
}

/**
 * The newsletter opt-in as a checkout component, for core's stepped checkout (added to a step by
 * {@link NewsletterCheckoutExtension}). The step saves the choice on the order (`Order.NewsletterOptIn`), and
 * {@link \SilverShop\Newsletter\Extension\NewsletterOrderExtension::onPlaceOrder()} subscribes from it when the order
 * is placed, whichever request places it (an offsite payment places the order on its return or webhook).
 */
class NewsletterOptInCheckoutComponent extends CheckoutComponent
{
    public function getFormFields(Order $order): FieldList
    {
        return FieldList::create(
            CheckboxField::create(
                'SubscribeNewsletter',
                _t(NewsletterCheckoutExtension::class . '.OptIn', 'Keep me up to date with news and offers by email'),
                (bool) NewsletterService::config()->get('checkout_default_checked')
            )
        );
    }

    public function validateData(Order $order, array $data): bool
    {
        return true;
    }

    public function getData(Order $order): array
    {
        return ['SubscribeNewsletter' => (bool) $order->getField('NewsletterOptIn')];
    }

    public function setData(Order $order, array $data): Order
    {
        $order->setField('NewsletterOptIn', !empty($data['SubscribeNewsletter']));
        $order->write();

        return $order;
    }
}
