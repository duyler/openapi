<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Schema;

enum JsonContainerKind
{
    case Array;

    case Object;
}
