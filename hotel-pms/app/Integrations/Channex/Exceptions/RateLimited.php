<?php

namespace App\Integrations\Channex\Exceptions;

/**
 * Channex rate limit reached (429): pause this property's updates for a minute.
 */
class RateLimited extends ChannexException {}
