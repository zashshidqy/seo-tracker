<?php

namespace App\Services\Platforms;

use App\Models\Website;

class WebsiteConnectorFactory
{
    public function __construct(
        private readonly WordPressConnector $wordPressConnector,
        private readonly GenericWebsiteConnector $genericConnector,
    ) {}

    public function forWebsite(Website $website): WebsiteConnectorInterface
    {
        if ($this->wordPressConnector->supports($website)) {
            return $this->wordPressConnector;
        }

        return $this->genericConnector;
    }
}
