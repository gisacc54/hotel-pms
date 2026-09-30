<?php

namespace App\Services;

use RuntimeException;

/**
 * A staff-account change that would break a rule (e.g. deactivating the last active admin).
 * The message is already translated; controllers show it as an error flash.
 */
final class StaffUserRuleViolation extends RuntimeException {}
