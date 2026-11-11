<?php

namespace App\Imports;

use RuntimeException;

/**
 * The signal that an "all or nothing" import has met its one bad row.
 *
 * An exception rather than a return value because it has to leave the
 * closure the transaction is running in — which is what rolls the
 * transaction back, and is the whole mechanism behind the acceptance
 * criterion for this task. It never reaches a screen: `Importer` catches
 * it and turns it into an outcome that says what happened.
 */
final class Abandoned extends RuntimeException {}
