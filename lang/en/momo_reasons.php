<?php

// Human messages for MoMo failure reasons (codes from MTN or set by MyWallet).
return [
    'APPROVAL_TIMEOUT' => 'The payment was not confirmed on the phone in time. No money was taken.',
    'NOT_FOUND_AT_MOMO' => 'Mobile Money did not register the request. No money was taken.',
    'MOMO_UNREACHABLE' => 'Mobile Money could not be reached. Please try again in a moment.',
    'MOMO_AUTH_ERROR' => 'The connection to Mobile Money failed (service configuration). Please try again later.',
    'MOMO_ERROR' => 'Mobile Money returned an error. Please try again.',
    'REQUEST_REJECTED' => 'Mobile Money refused the request.',
    'APPROVAL_REJECTED' => 'The payment was declined on the phone.',
    'PAYER_NOT_FOUND' => 'This number has no active Mobile Money account.',
    'PAYEE_NOT_FOUND' => 'The recipient number has no active Mobile Money account.',
    'NOT_ENOUGH_FUNDS' => 'Insufficient Mobile Money balance.',
    'PAYER_LIMIT_REACHED' => 'The Mobile Money account limit has been reached.',
    'PAYEE_NOT_ALLOWED_TO_RECEIVE' => 'The recipient account cannot receive this payment.',
    'NOT_ALLOWED' => 'This operation is not allowed by Mobile Money.',
    'NOT_ALLOWED_TARGET_ENVIRONMENT' => 'Wrong Mobile Money environment (configuration).',
    'INVALID_CALLBACK_URL_HOST' => 'Invalid callback address (configuration).',
    'INVALID_CURRENCY' => 'Currency not accepted by Mobile Money (configuration).',
    'EXPIRED' => 'The request expired before being confirmed.',
    'TRANSACTION_CANCELED' => 'The transaction was cancelled.',
    'INTERNAL_PROCESSING_ERROR' => 'Mobile Money could not process the transaction.',
    'SERVICE_UNAVAILABLE' => 'Mobile Money is temporarily unavailable.',
    'COULD_NOT_PERFORM_TRANSACTION' => 'Mobile Money could not perform the transaction.',
    'default' => 'The Mobile Money operation failed.',
];
