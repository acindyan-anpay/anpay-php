<?php

namespace Acindyan\Anpay\Exceptions;

/** 429: too many requests. The SDK already retried. */
class RateLimitException extends ApiException {}
