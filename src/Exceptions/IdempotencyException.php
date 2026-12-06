<?php

namespace Acindyan\Anpay\Exceptions;

/** 409: the Idempotency-Key was reused with a different request, or the first is still running. */
class IdempotencyException extends ApiException {}
