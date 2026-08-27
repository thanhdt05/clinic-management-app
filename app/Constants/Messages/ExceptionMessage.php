<?php

namespace App\Constants\Messages;

final class ExceptionMessage
{
    public const VALIDATION_FAILED = 'Validation failed';

    public const UNAUTHENTICATED = 'Unauthenticated';

    public const ACCESS_DENIED = 'Access denied';

    public const RESOURCE_NOT_FOUND = 'Resource not found';

    public const METHOD_NOT_ALLOWED = 'Method not allowed';

    public const TOO_MANY_REQUESTS = 'Too many requests. Please try again later.';

    public const UNEXPECTED_SERVER_ERROR = 'Unexpected server error';
}
