<?php

namespace Acindyan\Anpay\Exceptions;

/** A webhook or return signature is missing, wrong or too old. Treat the request as forged. */
class SignatureVerificationException extends AnpayException {}
