<?php

namespace Acindyan\Anpay\Exceptions;

/** 401: missing, unknown or revoked API key, or a bad request signature. */
class AuthenticationException extends ApiException {}
