<?php

declare(strict_types=1);

namespace SilverShop\Newsletter\Extension;

use SilverShop\Checkout\CheckoutComponentConfig;
use SilverShop\Checkout\Component\Terms;
use SilverShop\Checkout\Step\ContactDetails;
use SilverShop\Forms\CheckoutForm;
use SilverShop\Newsletter\Checkout\NewsletterOptInCheckoutComponent;
use SilverShop\Newsletter\Service\NewsletterService;
use SilverShop\Page\CheckoutPage;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\Form;
use SilverStripe\Security\Security;

/**
 * The newsletter opt-in checkbox in the checkout.
 *
 * One-page checkout: added to the OrderForm via the composable `updateOrderForm` extend hook (core's
 * CheckoutPageController::OrderForm() fires it). This stacks with any other checkout-touching module instead of
 * overriding the SinglePageCheckoutComponentConfig Injector service (which silvershop-suite/vat-compliance already
 * claims) — the plan's "one real checkout design decision". The checkbox is read back from the submitting request by
 * {@link NewsletterOrderExtension::onPlaceOrder()}.
 *
 * Stepped checkout: added once, on the step set in `NewsletterService.checkout_step`, as a
 * {@link NewsletterOptInCheckoutComponent} in the step form's component config, so core validates and saves it with
 * the step (on the order); {@link NewsletterOrderExtension::onPlaceOrder()} subscribes from the saved choice.
 *
 * Only attached when silvershop/core is installed (guarded in the module's _config.php), so it is never analysed
 * or loaded on a core-less site.
 */
class NewsletterCheckoutExtension extends Extension
{
    /**
     * The stepped checkout steps that can show the opt-in.
     */
    private const STEPS = ['contactdetails', 'shippingaddress', 'summary'];

    public function updateOrderForm($form): void
    {
        if (!(bool) NewsletterService::config()->get('checkout_enabled')) {
            return;
        }
        $fields = $form->Fields();
        if ($fields->dataFieldByName('SubscribeNewsletter')) {
            return;
        }

        $default = (bool) NewsletterService::config()->get('checkout_default_checked');
        $fields->push(
            CheckboxField::create(
                'SubscribeNewsletter',
                _t(
                    self::class . '.OptIn',
                    'Keep me up to date with news and offers by email'
                ),
                $default
            )
        );
    }

    public function updateContactDetailsForm($form): void
    {
        $this->addToStepForm($form, 'contactdetails');
    }

    public function updateShippingAddressForm($form): void
    {
        $this->addToStepForm($form, 'shippingaddress');
    }

    /**
     * The summary step: the component joins its config before core builds the confirmation form, just above the
     * terms.
     */
    public function updateConfirmationComponentConfig($config): void
    {
        if ($this->stepShowingOptIn() !== 'summary' || !$config instanceof CheckoutComponentConfig) {
            return;
        }
        if ($config->getComponentByType(NewsletterOptInCheckoutComponent::class) !== null) {
            return;
        }
        $config->addComponent(NewsletterOptInCheckoutComponent::create(), Terms::class);
    }

    /**
     * The step that shows the opt-in in the stepped checkout: the configured `checkout_step`, with 'auto' the
     * contact details step (where the email is entered) when the checkout shows it, else the summary step. '' when
     * the checkout opt-in is off.
     */
    private function stepShowingOptIn(): string
    {
        if (!(bool) NewsletterService::config()->get('checkout_enabled')) {
            return '';
        }
        $step = (string) NewsletterService::config()->get('checkout_step');
        if ($step !== 'auto') {
            return in_array($step, self::STEPS, true) ? $step : '';
        }

        $steps = array_keys((array) CheckoutPage::config()->get('steps'));
        $skipped = ContactDetails::config()->get('skip_if_logged_in') && Security::getCurrentUser();

        return in_array('contactdetails', $steps, true) && !$skipped ? 'contactdetails' : 'summary';
    }

    private function addToStepForm($form, string $step): void
    {
        if ($this->stepShowingOptIn() !== $step || !$form instanceof CheckoutForm) {
            return;
        }
        $config = $form->getConfig();
        if ($config->getComponentByType(NewsletterOptInCheckoutComponent::class) !== null) {
            return;
        }
        $config->addComponent(NewsletterOptInCheckoutComponent::create());

        // The form is built already: add the component's (namespaced) field and its saved value.
        $component = $config->getComponents()->last();
        $data = $component->getData($config->getOrder());
        foreach ($component->getFormFields($config->getOrder()) as $field) {
            $form->Fields()->push($field);
        }
        $form->loadDataFrom($data, Form::MERGE_IGNORE_FALSEISH);

        // After a refused submit core restores the posted values while building the form, before this field existed:
        // restore it too.
        $request = $form->getController()?->getRequest();
        $posted = $request?->hasSession()
            ? $request->getSession()->get(sprintf('FormInfo.%s.data', $form->FormName()))
            : null;
        if (is_array($posted)) {
            $form->loadDataFrom(array_intersect_key($posted, $data), Form::MERGE_IGNORE_FALSEISH);
        }
    }
}
