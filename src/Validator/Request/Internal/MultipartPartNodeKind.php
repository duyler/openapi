<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Request\Internal;

/** @internal */
enum MultipartPartNodeKind
{
    case Leaf;

    case NamedLevel;

    case PositionalLevel;
}
