<?php

namespace Acindyan\Anpay\Exceptions;

/** 403: the key can't do this (wrong key type, paused site, business not approved for live). */
class PermissionException extends ApiException {}
