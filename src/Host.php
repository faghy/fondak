<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/**
 * A program that embeds Fondak and signs its users in, such as the Plesk
 * extension: it decides which databases the visitor may open and gives
 * the account to open each of them. Fondak then shows no login page.
 *
 * Fondak asks databases() on every request, so a revoked access takes
 * effect at once, and open() only when it has no valid account for a
 * database yet; the account is kept encrypted in Fondak's session.
 */
interface Host
{
    /**
     * Databases the visitor may open, or null when the visitor is not
     * signed in to the host (Fondak then answers 403).
     *
     * @return ?list<array{name:string, note?:string}>
     */
    public function databases(): ?array;

    /**
     * The account to open one of those databases.
     *
     * @return array{
     *   server: array{name:string, host:string, port:int, sslmode:string},
     *   user: string, password: string,
     *   role?: ?string,      role to SET after connecting (the database's owner)
     *   read_only?: bool,
     *   expires?: int,       Unix time after which the account no longer works
     *   label?: string,      the name to show for the visitor
     * }
     */
    public function open(string $database): array;

    /**
     * Sign out: the accounts given by open() during this session, to
     * revoke them. Returns where to send the visitor.
     *
     * @param list<array> $opened
     */
    public function close(array $opened): string;
}
