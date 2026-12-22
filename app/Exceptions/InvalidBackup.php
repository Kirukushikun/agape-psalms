<?php

namespace App\Exceptions;

/** The file is not a backup this app can read. The message says why, in words a person can act on. */
class InvalidBackup extends \RuntimeException {}
