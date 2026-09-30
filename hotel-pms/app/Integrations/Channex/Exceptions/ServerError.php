<?php

namespace App\Integrations\Channex\Exceptions;

/**
 * Channex had a server error (5xx): retry later.
 */
class ServerError extends ChannexException {}
