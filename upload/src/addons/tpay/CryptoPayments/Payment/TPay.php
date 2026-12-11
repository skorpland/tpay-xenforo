<?php

namespace tpay\CryptoPayments\Payment;

use XF\Entity\PurchaseRequest;
use XF\Mvc\Controller;
use XF\Payment\AbstractProvider;
use XF\Payment\CallbackState;
use XF\Purchasable\Purchase;

/*
 * Provider: TPay
 *  
 */

class TPay extends AbstractProvider
{
    protected $cbVersion = '2023-04-28';

    public function getTitle()
    {
        return 'TPay';
    }

    public function getApiEndpoint()
    {
        return 'https://api.21t.cc';
    }

    public function verifyConfig(array &$options, &$errors = [])
    {
        if (empty($options['api_key']))
        {
            $errors[] = \XF::phrase('ncp_you_must_provide_an_api_key');
            return false;
        }

        if (empty($options['webhook_secret']))
        {
            $errors[] = \XF::phrase('ncp_you_must_provide_a_webhook_secret');
            return false;
        }

        return true;
    }

    protected function getPaymentParams(PurchaseRequest $purchaseRequest, Purchase $purchase)
    {
        $paymentProfile = $purchase->paymentProfile;
        $merchant_key = $paymentProfile->options['api_key'];

        return [
            'purchaseRequest' => $purchaseRequest,
            'paymentProfile' => $paymentProfile,
            'purchaser' => $purchase->purchaser,
            'purchase' => $purchase,
            'purchasableTypeId' => $purchase->purchasableTypeId,
            'purchasableId' => $purchase->purchasableId,
            'merchant_key' => $merchant_key,
            'amount' => $purchase->cost
        ];
    }

    public function initiatePayment(Controller $controller, PurchaseRequest $purchaseRequest, Purchase $purchase)
    {
        $paymentRepo = \XF::repository('XF:Payment');
        $merchant_key = trim((string) $purchase->paymentProfile->options['api_key']);
        $callbackUrl = $this->getCallbackUrl();
        $sep = (strpos($callbackUrl, '?') === false) ? '?' : '&';
        $notifyUrl = $callbackUrl . $sep . '_xfRequestKey=' . urlencode($purchaseRequest->request_key);

        $queryParams = [
            'merchant_id'  => $merchant_key,
            'order_id'     => $purchaseRequest->request_key,
            'amount'       => number_format((float) $purchase->cost, 2, '.', ''),
            'currency'     => strtoupper((string) ($purchase->currency ?: 'INR')),
            'item_name'    => substr((string) $purchase->title, 0, 99),
            'description'  => substr((string) $purchase->description, 0, 199),
            'name'         => $purchase->purchaser ? $purchase->purchaser->username : '',
            'email'        => $purchase->purchaser ? $purchase->purchaser->email : '',
            'return_url'   => $purchase->returnUrl,
            'cancel_url'   => $purchase->cancelUrl,
            'notify_url'   => $notifyUrl,
            'test_mode'    => (strpos($merchant_key, '_') !== false) ? 1 : 0,
        ];

        $paymentRepo->logCallback(
            $purchaseRequest->request_key,
            $this->providerId,
            $purchaseRequest->request_key,
            'info',
            'Payment initiated',
            ['params' => $queryParams],
            $purchase->purchaser ? $purchase->purchaser->user_id : 0
        );

        return $controller->redirect($this->getApiEndpoint() . '/payment-form?' . http_build_query($queryParams));
    }

    /**
     * @param \XF\Http\Request $request
     *
     * @return CallbackState
     */
    public function setupCallback(\XF\Http\Request $request)
    {
        $state = new CallbackState();

        $post = $request->filter([
            'order_id'        => 'str',
            'amt'             => 'str',
            'amount'          => 'str',
            'curr'            => 'str',
            'currency'        => 'str',
            'received'        => 'str',
            'status'          => 'str',
            'tpay_payment_id' => 'str',
            'tpay_signature'  => 'str',
            '_xfRequestKey'   => 'str',
        ]);

        $state->inputRaw = $request->getInputRaw();
        $state->payload = $post;
        $state->requestKey = $post['_xfRequestKey'] ?: $post['order_id'];
        $state->transactionId = $post['tpay_payment_id'];
        $state->tpay_payment_id = $post['tpay_payment_id'];
        $state->tpay_signature = $post['tpay_signature'];
        $state->eventType = $post['status'];
        $state->event = $post;

        return $state;
    }

    public function validateCallback(CallbackState $state)
    {
        if (empty($state->tpay_signature))
        {
            $state->logType = 'error';
            $state->logMessage = 'Webhook received from TPay does not contain a signature.';
            $state->httpCode = 400;

            return false;
        }

        $profile = $state->getPaymentProfile();
        $secret = $profile ? (string) ($profile->options['webhook_secret'] ?? '') : '';
        if ($secret === '')
        {
            $state->logType = 'error';
            $state->logMessage = 'TPay webhook_secret is not configured.';
            $state->httpCode = 500;

            return false;
        }

        if ($this->verifyCallbackSignature($state->payload ?? [], $state->tpay_signature, $secret))
        {
            return true;
        }

        $state->logType = 'error';
        $state->logMessage = 'Webhook received from TPay could not be verified as being valid. Secret mismatch.';
        $state->httpCode = 400;

        return false;
    }

    public function getPaymentResult(CallbackState $state)
    {
        $status = strtolower((string) ($state->eventType ?? ''));
        if (!empty($state->tpay_payment_id) && ($status === 'captured' || $status === 'success'))
        {
            $state->paymentResult = CallbackState::PAYMENT_RECEIVED;
        }
    }

    public function prepareLogData(CallbackState $state)
    {
        $state->logDetails = is_array($state->event) ? $state->event : [];
        $state->logDetails['eventType'] = $state->eventType;
    }

    public function supportsRecurring(\XF\Entity\PaymentProfile $paymentProfile, $unit, $amount, &$result = self::ERR_NO_RECURRING)
    {
        return false;
    }

    protected function verifyCallbackSignature($payload, $sigHeader, $secret)
    {
        if (!is_array($payload) || empty($sigHeader) || empty($secret))
        {
            return false;
        }

        $txnid = (string) ($payload['order_id'] ?? '');
        $amount = (string) ($payload['amt'] !== '' ? $payload['amt'] : ($payload['amount'] ?? ''));
        $status = (string) ($payload['status'] ?? '');
        $currency = (string) ($payload['curr'] !== '' ? $payload['curr'] : ($payload['currency'] ?? 'INR'));
        $received = (string) ($payload['received'] !== '' ? $payload['received'] : ($amount . $currency));
        $paymentId = (string) ($payload['tpay_payment_id'] ?? '');

        $local_signature = md5($txnid . $currency . $amount . $received . $secret . $status);
        if (hash_equals($local_signature, (string) $sigHeader))
        {
            return true;
        }

        if ($paymentId !== '' && $txnid !== '')
        {
            $hmac = hash_hmac('sha256', $txnid . '|' . $paymentId, $secret);
            if (hash_equals($hmac, (string) $sigHeader))
            {
                return true;
            }
        }

        return false;
    }

    protected function getHttpClient()
    {
        $client = \XF::app()->http()->client();
        return $client;
    }

    protected function getHeaders()
    {
        return ['headers' => [
            'Content-Type' => 'application/json',
            'X-CC-Version' => $this->cbVersion
        ]];
    }
}
