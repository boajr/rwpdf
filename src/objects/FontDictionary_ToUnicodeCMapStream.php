<?php

namespace Boajr\PDF\Objects;

use Boajr\PDF\Parser\PDFObjectDictionary;


/**
 * Classe che rappresenta un ToUnicode stream come specificato a pagina 338 del
 * file ISO_32000-2-2020_sponsored.pdf
 * 
 * Si potrebbe ottimizzare la cmap usando i bfrange del tipo
 *   <a0> <a3> [<0020> <0025> <0065> <0032>]
 * ma non soro riuscito a trovare della documentazione che mi dica se sono
 * standard e quanti calori possono esserci dentro all'array (100 anche qui?)
 */
class FontDictionary_ToUnicodeCMapStream extends Stream
{
    const CODESPACE_1BYTE = 1;
    const CODESPACE_2BYTES = 2;

    private static int $cMapNum = 0;

    private bool $oneByte = true;

    private array $all_bfchars = [];
    private array $bfchars = [];

    private array $all_bfranges = [];
    private array $bfranges = [];

    public static function resetCMapCounter()
    {
        self::$cMapNum = 0;
    }

    public function __construct(InternalState $internalState, PDFObjectDictionary|int $src_or_codespace, ?array $chars = null)
    {
        $this->internalState = $internalState;

        if ($src_or_codespace instanceof PDFObjectDictionary) {
            $src_or_codespace->SetLinkedObject($this);
            $this->setStreamData($src_or_codespace, true);
            return;
        }

        $this->oneByte = $src_or_codespace == static::CODESPACE_1BYTE;
        $this->setStreamData(null, true);

        // converte la mappatura da UTF-8 => indice a indice => UTF-16
        $utf16 = mb_convert_encoding(array_keys($chars), 'UTF-16BE', 'UTF-8');
        $idx = [];
        if ($this->oneByte) {
            foreach ($chars as $i)
                $idx[] = ord($i);
        } else {
            foreach ($chars as $i)
                $idx[] = unpack('n', $i)[1];
        }

        $chars = array_combine($idx, $utf16);
        ksort($chars);

        $first_i = -2;
        $first_o = -2;
        $num = 0;
        foreach ($chars as $i => $c) {
            $o = unpack(strlen($c) == 2 ? 'n' : 'N', $c)[1];
            if ($o == 0xFB01)
                $o = 0x00660069;
            elseif ($o == 0xFB02)
                $o = 0x0066006C;

            if ($i != $first_i + $num || ($i >> 8) != ($first_i >> 8) || $o != $first_o + $num) {
                $this->aggiungi($first_i, $first_o, $num);

                $first_i = $i;
                $first_o = $o;
                $num = 1;
                continue;
            }

            ++$num;
        }
        $this->aggiungi($first_i, $first_o, $num);

        if (count($this->bfchars))
            $this->all_bfchars[] = $this->bfchars;

        if (count($this->bfranges))
            $this->all_bfranges[] = $this->bfranges;
    }

    protected function aggiungi(int $i, int $o, int $num)
    {
        if (!$num)
            return;
        $val = [$i];
        if ($num > 1)
            $val[] = $i + $num - 1;
        $val[] = $o;

        if ($num > 1) {
            if (count($this->bfranges) >= 100) {
                $this->all_bfranges[] = $this->bfranges;
                $this->bfranges = [];
            }
            $this->bfranges[] = $val;
        } else {
            if (count($this->bfchars) >= 100) {
                $this->all_bfchars[] = $this->bfchars;
                $this->bfchars = [];
            }
            $this->bfchars[] = $val;
        }
    }

    protected function get_stream_data(int $ver): string
    {
        $pad = $this->oneByte ? 2 : 4;

        $data =
            "/CIDInit /ProcSet findresource begin\r\n" .
            "12 dict begin\r\n" .
            "begincmap\r\n" .
            "/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\r\n" .
            "/CMapName /ToUnicode-" . str_pad(++self::$cMapNum, 3, '0', STR_PAD_LEFT) . " def\r\n" .
            "/CMapType 2 def\r\n" .
            "1 begincodespacerange\r\n" .
            "  " . ($this->oneByte ? '<00> <FF>' : '<0000> <FFFF>') . "\r\n" .
            "endcodespacerange\r\n";

        foreach ($this->all_bfchars as $bfchars) {
            $data .= count($bfchars) . " beginbfchar\r\n";

            foreach ($bfchars as $v)
                $data .= '  <'
                    . str_pad(dechex($v[0]), $pad, '0', STR_PAD_LEFT)
                    . '> <'
                    . str_pad(dechex($v[1]), $v[1] > 65535 ? 8 : 4, '0', STR_PAD_LEFT)
                    . ">\r\n";

            $data .= "endbfchar\r\n";
        }

        foreach ($this->all_bfranges as $bfranges) {
            $data .= count($bfranges) . " beginbfrange\r\n";

            foreach ($bfranges as $v)
                $data .= '  <'
                    . str_pad(dechex($v[0]), $pad, '0', STR_PAD_LEFT)
                    . '> <'
                    . str_pad(dechex($v[1]), $pad, '0', STR_PAD_LEFT)
                    . '> <'
                    . str_pad(dechex($v[2]), $v[2] > 65535 ? 8 : 4, '0', STR_PAD_LEFT)
                    . ">\r\n";

            $data .= "endbfrange\r\n";
        }

        return $data .
            "endcmap\r\n" .
            "CMapName currentdict /CMap defineresource pop\r\n" .
            "end\r\n" .
            "end";
    }
}
