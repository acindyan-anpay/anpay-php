<?php

namespace Acindyan\Anpay\Exceptions;

/** anpay could not be reached (network, DNS, timeout). Safe to retry with the same Idempotency-Key. */
class ApiConnectionException extends AnpayException {}
