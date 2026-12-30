<?php

namespace Clue\Tests\StreamFilter;

class ThrowingFilter extends \php_user_filter
{
    private $thrown = false;

    /** @return int */
    #[\ReturnTypeWillChange]
    public function filter($in, $out, &$consumed, $closing)
    {
        // throw only once, PHP invokes this again when closing the stream
        if (!$this->thrown) {
            $this->thrown = true;
            throw new \DomainException();
        }

        return PSFS_PASS_ON;
    }
}
