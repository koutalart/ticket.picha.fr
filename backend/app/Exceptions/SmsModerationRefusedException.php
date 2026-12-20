<?php

declare(strict_types=1);

namespace HiEvents\Exceptions;

/**
 * The moderator refused the SMS, failed or did not answer: nothing left.
 */
class SmsModerationRefusedException extends SmsGatewayException {}
