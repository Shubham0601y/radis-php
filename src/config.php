<?php

declare(strict_types=1);

namespace Radis;

final class Config
{
    /**
     * Keep this hostname aligned with the Node.js SDK.
     * Customers do not configure the API URL.
     */
    public const API_BASE_URL = 'https://galactic-palegoldenrod-gerbil-45.hostingersite.com';
    public const API_PATH = '/api/v1/cache';
    public const DEFAULT_TIMEOUT = 10.0;
}