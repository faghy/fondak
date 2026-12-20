<?php
// Fondak: a web tool for PostgreSQL databases.
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

const FONDAK = true;

require __DIR__ . '/src/bootstrap.php';

Fondak\App::run();
