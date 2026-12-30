<?php

namespace Clue\Tests\StreamFilter;

class CallableStub
{
    public static function upperStaticWithEnd($chunk = null)
    {
        return $chunk === null ? '!' : strtoupper($chunk);
    }

    public function upper($chunk)
    {
        return strtoupper($chunk);
    }

    public function upperWithEnd($chunk = null)
    {
        return $chunk === null ? '!' : strtoupper($chunk);
    }

    public function __invoke($chunk = null)
    {
        return $chunk === null ? '!' : strtoupper($chunk);
    }
}
