<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

/** Cloudflare did not do what it was asked; the code is the HTTP status */
class ApiException extends \RuntimeException
{
}
