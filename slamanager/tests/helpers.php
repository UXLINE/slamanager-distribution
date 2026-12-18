<?php

// SPDX-License-Identifier: GPL-3.0-or-later

function verify_slamanager(bool $ok, string $test): void
{
    if (!$ok) {
        throw new \RuntimeException($test);
    }
    echo "OK $test\n";
}

function reject_slamanager(callable $fn, string $label): void
{
    try {
        $fn();
    } catch (\DomainException $e) {
        verify_slamanager(true, $label);
        return;
    }
    throw new \RuntimeException($label);
}
