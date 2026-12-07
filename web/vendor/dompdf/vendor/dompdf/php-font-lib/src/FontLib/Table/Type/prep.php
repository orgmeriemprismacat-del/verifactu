<?php

namespace FontLib\Table\Type;

/**
 * The TrueType prep table contains opaque font instructions, like fpgm.
 * Preserve its bytes when php-font-lib subsets the embedded DejaVu font.
 */
class prep extends fpgm
{
}
