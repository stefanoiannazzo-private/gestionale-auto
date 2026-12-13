<?php

namespace App\Services\Publishing;

use App\Services\Publishing\Channels\Channel;
use App\Services\Publishing\Channels\PortalChannel;
use App\Services\Publishing\Channels\SimulatorChannel;
use App\Services\Publishing\Channels\SiteChannel;

/** Elenco dei canali disponibili. Il simulatore esiste solo fuori dalla produzione e se abilitato. */
class ChannelRegistry
{
    /** @return array<string, Channel> */
    public function all(): array
    {
        $channels = ['site' => app(SiteChannel::class)];
        if ($this->simulatorEnabled()) {
            $channels['simulator'] = app(SimulatorChannel::class);
        }
        foreach (config('channels.portals') as $key => $portal) {
            $channels[$key] = new PortalChannel($key, $portal['name'], $portal['note']);
        }

        return $channels;
    }

    public function get(string $key): ?Channel
    {
        return $this->all()[$key] ?? null;
    }

    public function simulatorEnabled(): bool
    {
        return ! app()->isProduction() && app()->environment(['local', 'testing']) && (bool) config('channels.simulator');
    }
}
