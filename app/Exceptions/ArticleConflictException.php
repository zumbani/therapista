<?php

namespace App\Exceptions;

use RuntimeException;

/** Someone saved this article after it was opened here. */
class ArticleConflictException extends RuntimeException {}
