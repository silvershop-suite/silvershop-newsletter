<?php

declare(strict_types=1);

namespace SilverShop\Newsletter\Tests\Extension;

use SilverShop\Cart\ShoppingCart;
use SilverShop\Checkout\CheckoutComponentConfig;
use SilverShop\Checkout\Component\CustomerDetails;
use SilverShop\Checkout\Component\Notes;
use SilverShop\Checkout\Component\Terms;
use SilverShop\Forms\CheckoutForm;
use SilverShop\Forms\PaymentForm;
use SilverShop\Model\Order;
use SilverShop\Newsletter\Checkout\NewsletterOptInCheckoutComponent;
use SilverShop\Newsletter\Model\NewsletterSubscription;
use SilverShop\Newsletter\Service\NewsletterService;
use SilverShop\Page\CheckoutPage;
use SilverShop\Page\CheckoutPageController;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;

/**
 * The newsletter opt-in in core's stepped checkout: shown once, on the configured step, saved on the order with that
 * step, and subscribed from the order when it is placed, whichever request places it. The one-page checkout keeps
 * reading the checkbox from the submitting request.
 */
class SteppedCheckoutOptInTest extends SapphireTest
{
    protected $usesDatabase = true;

    /**
     * The opt-in's field name on a step built from a namespaced component config (contact details, addresses).
     */
    private const STEP_FIELD = 'SilverShop-Newsletter-Checkout-NewsletterOptInCheckoutComponent_SubscribeNewsletter';

    private CheckoutPageController $controller;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Config::modify()->set(NewsletterService::class, 'checkout_enabled', true);
        Config::modify()->set(NewsletterService::class, 'checkout_default_checked', false);
        Config::modify()->set(NewsletterService::class, 'checkout_step', 'auto');
        Config::modify()->set(NewsletterService::class, 'double_opt_in', true);
        $this->steps(['contactdetails', 'shippingaddress', 'summary']);

        $this->order = Order::create([
            'Status' => 'Cart',
            'FirstName' => 'Jo',
            'Surname' => 'Jansen',
            'Email' => 'jo@example.com',
        ]);
        $this->order->write();
        ShoppingCart::singleton()->setCurrent($this->order);

        $request = new HTTPRequest('GET', '/checkout');
        $request->setSession(new Session([]));
        $this->controller = CheckoutPageController::create();
        $this->controller->setRequest($request);
    }

    public function testTheContactDetailsStepAsksAndSavesTheOptIn(): void
    {
        $form = $this->contactForm();
        $this->assertNotNull($form->Fields()->dataFieldByName(self::STEP_FIELD));
        $this->assertNull(
            $this->summaryConfig()->getComponentByType(NewsletterOptInCheckoutComponent::class),
            'The opt-in shows on one step only'
        );

        $form->loadDataFrom([
            'SilverShop-Checkout-Component-CustomerDetails_FirstName' => 'Jo',
            'SilverShop-Checkout-Component-CustomerDetails_Surname' => 'Jansen',
            'SilverShop-Checkout-Component-CustomerDetails_Email' => 'jo@example.com',
            self::STEP_FIELD => 1,
        ]);
        // As core's contact details step saves: with the form's own config.
        $form->getConfig()->setData($form->getData());

        $this->assertTrue((bool) Order::get()->byID($this->order->ID)->NewsletterOptIn);
        $this->assertSame(1, (int) $this->contactForm()->Fields()->dataFieldByName(self::STEP_FIELD)->dataValue());
    }

    public function testPlacingTheOrderSubscribesFromTheSavedOptIn(): void
    {
        $this->order->NewsletterOptIn = true;
        $this->order->write();

        // No checkout POST in this request, as when an offsite payment places the order on its return or webhook.
        $this->order->extend('onPlaceOrder');

        $subscription = NewsletterSubscription::get()->filter('Email', 'jo@example.com')->first();
        $this->assertInstanceOf(NewsletterSubscription::class, $subscription);
        $this->assertSame('checkout', $subscription->Source);
        $this->assertSame(NewsletterSubscription::STATUS_PENDING, $subscription->Status);
        $this->assertEmailSent('jo@example.com');
    }

    public function testWithoutTheOptInPlacingSubscribesNobody(): void
    {
        $form = $this->contactForm();
        $form->loadDataFrom([
            'SilverShop-Checkout-Component-CustomerDetails_FirstName' => 'Jo',
            'SilverShop-Checkout-Component-CustomerDetails_Surname' => 'Jansen',
            'SilverShop-Checkout-Component-CustomerDetails_Email' => 'jo@example.com',
        ]);
        $form->getConfig()->setData($form->getData());

        $order = Order::get()->byID($this->order->ID);
        $this->assertFalse((bool) $order->NewsletterOptIn);
        $order->extend('onPlaceOrder');
        $this->assertSame(0, NewsletterSubscription::get()->count());
    }

    public function testTheSummaryStepAsksAboveTheTerms(): void
    {
        Config::modify()->set(NewsletterService::class, 'checkout_step', 'summary');
        $this->assertNull($this->contactForm()->Fields()->dataFieldByName(self::STEP_FIELD));

        $config = $this->summaryConfig();
        $this->assertSame(
            [Notes::class, NewsletterOptInCheckoutComponent::class, Terms::class],
            array_map('get_class', $config->getComponents()->toArray())
        );
        $form = PaymentForm::create($this->controller, 'ConfirmationForm', $config);
        $this->assertNotNull($form->Fields()->dataFieldByName('SubscribeNewsletter'));

        // As core's summary step saves before it places the order.
        $config->setData(['SubscribeNewsletter' => 1]);
        $this->assertTrue((bool) Order::get()->byID($this->order->ID)->NewsletterOptIn);
    }

    public function testWithoutAContactDetailsStepAutoAsksOnTheSummary(): void
    {
        $this->steps(['shippingaddress', 'summary']);

        $this->assertNotNull($this->summaryConfig()->getComponentByType(NewsletterOptInCheckoutComponent::class));
    }

    public function testTheOptInStartsTickedWhenConfigured(): void
    {
        Config::modify()->set(NewsletterService::class, 'checkout_default_checked', true);

        $this->assertSame(1, (int) $this->contactForm()->Fields()->dataFieldByName(self::STEP_FIELD)->dataValue());
    }

    public function testNoStepOrNoCheckoutOptInLeavesTheStepsAlone(): void
    {
        Config::modify()->set(NewsletterService::class, 'checkout_step', '');
        $this->assertNull($this->contactForm()->Fields()->dataFieldByName(self::STEP_FIELD));
        $this->assertNull($this->summaryConfig()->getComponentByType(NewsletterOptInCheckoutComponent::class));

        Config::modify()->set(NewsletterService::class, 'checkout_step', 'auto');
        Config::modify()->set(NewsletterService::class, 'checkout_enabled', false);
        $this->assertNull($this->contactForm()->Fields()->dataFieldByName(self::STEP_FIELD));
        $this->assertNull($this->summaryConfig()->getComponentByType(NewsletterOptInCheckoutComponent::class));
    }

    public function testTheOnePageCheckoutStillReadsTheSubmittedCheckbox(): void
    {
        $form = Form::create($this->controller, 'OrderForm', FieldList::create(), FieldList::create());
        $this->controller->extend('updateOrderForm', $form);
        $this->assertNotNull($form->Fields()->dataFieldByName('SubscribeNewsletter'));

        $request = new HTTPRequest('POST', '/checkout/OrderForm', [], ['SubscribeNewsletter' => '1']);
        Injector::inst()->registerService($request, HTTPRequest::class);
        try {
            $this->order->extend('onPlaceOrder');
        } finally {
            Injector::inst()->unregisterNamedObject(HTTPRequest::class);
        }

        $this->assertSame(1, NewsletterSubscription::get()->filter('Email', 'jo@example.com')->count());
    }

    /**
     * @param array<int, string> $steps
     */
    private function steps(array $steps): void
    {
        Config::modify()->set(CheckoutPage::class, 'steps', array_fill_keys($steps, 'unused'));
    }

    private function contactForm(): CheckoutForm
    {
        $config = CheckoutComponentConfig::create($this->order);
        $config->addComponent(CustomerDetails::create());
        $form = CheckoutForm::create($this->controller, 'ContactDetailsForm', $config);
        $this->controller->extend('updateContactDetailsForm', $form);

        return $form;
    }

    private function summaryConfig(): CheckoutComponentConfig
    {
        $config = CheckoutComponentConfig::create($this->order, false);
        $config->addComponent(Notes::create());
        $config->addComponent(Terms::create());
        $this->controller->extend('updateConfirmationComponentConfig', $config);

        return $config;
    }
}
