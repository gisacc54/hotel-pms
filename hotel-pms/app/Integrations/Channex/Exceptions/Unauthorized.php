<?php

namespace App\Integrations\Channex\Exceptions;

/**
 * The API key was rejected (401/403): check it belongs to the Channex staging account.
 */
class Unauthorized extends ChannexException {}
