<?php

namespace App\Integrations;

use InvalidArgumentException;

class ZebraLabel
{
    public function render(string $serial, string $productKey): string
    {
        if (! preg_match('/^[\x20-\x7E]{1,100}$/D', $serial) || ! preg_match('/^[A-Z0-9]{5}(?:-[A-Z0-9]{5}){4}$/iD', $productKey)) {
            throw new InvalidArgumentException('Nieprawidłowy serial lub klucz produktu.');
        }

        $serialFont = strlen('Serial Number: '.$serial) <= 63 ? '^ADN,18,10' : '^AAN,18,5';
        $serialField = $this->encode('Serial Number: '.$serial);
        $keyField = $this->encode(strtoupper($productKey));

        return "^XA^PW800^LL160^LH0,0^LS0^PON^FWN\n"
            ."^FO20,18{$serialFont}^FH\\^FD{$serialField}^FS\n"
            ."^FO20,66^ADN,36,20^FH\\^FD{$keyField}^FS\n"
            .'^PQ1,0,1,N^XZ';
    }

    private function encode(string $value): string
    {
        return implode('', array_map(fn (string $character): string => sprintf('\\%02X', ord($character)), str_split($value)));
    }
}
