<?php

namespace PumpItUp\Support;

use Composer\InstalledVersions;

/**
 * Which shared Pump It Up packages the running app has installed, and at what version. The ops console and
 * Flare context read this, so an error report says which package build it came from.
 */
class Packages
{
    public const VENDOR = 'pumpitup';

    /** @return array<string, string> package name => installed version (or reference) */
    public function installed(): array
    {
        $out = [];

        foreach (InstalledVersions::getInstalledPackages() as $name) {
            if (str_starts_with($name, self::VENDOR.'/')) {
                $out[$name] = (string) (InstalledVersions::getPrettyVersion($name) ?? InstalledVersions::getReference($name) ?? 'dev');
            }
        }

        ksort($out);

        return $out;
    }
}
