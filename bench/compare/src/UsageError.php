<?php

declare(strict_types=1);

namespace PdfBench;

/** A wrong command line or a missing input; the message tells the user what to do. */
final class UsageError extends \RuntimeException
{
}
