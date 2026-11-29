<?php

namespace Boajr\PDF\Objects;

use Boajr\PDF\font\Font;
use Boajr\PDF\Parser\PDFObjectArray;


class FontDictionary_CIDWidthsArray extends FullArray
{
    private int $last_i = -2;
    private int $last_w = 0;
    private int $count_w = 0;
    private bool $sameWidth = false;
    private array $wArray = [];

    public function __construct(InternalState $internalState, PDFObjectArray|array $src, ?Font $font = null)
    {
        $this->internalState = $internalState;

        $this->setElementType([Entry::NUMBER, Entry::ARRAY => FontDictionary_WidthsArray::class], true);

        if ($src instanceof PDFObjectArray) {
            $src->SetLinkedObject($this);
            foreach ($src as $elem) {
                $this->addElement($elem);
            }
            return;
        }

        // creo l'array che ad ogni font associa la larghezza
        $widths = [];
        foreach (unpack('n*', implode('', $src)) as $idx) {
            $widths[$idx] = $font->getGlyphWidth($idx);
        }
        ksort($widths);

        $defW = $font->fontDescriptorData->MissingWidth;
        foreach ($widths as $i => $w) {
            // se la larghezza è quella di default non la inserisco
            if ($w == $defW) {
                $this->chiudiBlocco();
                $this->last_i = -2;
                continue;
            }

            // se il carattere non è successivo all'inserimento precedente
            // chiudo il blocco e riparto
            if ($i != $this->last_i + 1) {
                $this->chiudiBlocco($i, $w);
                continue;
            }

            // se sto processando un blocco della stessa larghezza, verifico se
            // lo devo ampliare, altrimenti lo chiudo e riparto
            if ($this->sameWidth) {
                if ($w == $this->last_w) {
                    $this->last_i = $i;
                } else {
                    $this->chiudiBlocco($i, $w);
                }
                continue;
            }

            // se sono a tre caratteri consecutivi con la stessa larghezza
            // trasformo il blocco
            if ($w == $this->last_w) {
                if (++$this->count_w >= 3) {
                    // se l'array delle lunghezze è più lungo di 2 lo accorcio e lo
                    // salvo
                    if (count($this->wArray) > 1) {
                        $this->chiudiBlocco($i, $w, -2);
                    }

                    // inizio un blocco della stessa larghezza
                    $this->sameWidth = true;
                    continue;
                }
            } else {
                $this->count_w = 1;
            }

            $this->last_i = $i;
            $this->last_w = $w;
            $this->wArray[] = $w;
        }

        $this->chiudiBlocco();
    }

    private function chiudiBlocco(?int $i = null, ?int $w = null, ?int $back = 0)
    {
        // verifico se devo chiudere il blocco attuale
        if ($this->last_i >= 0) {
            if ($this->sameWidth) {
                $this[] = $this->last_i;
                $this[] = $this->last_w;
            } else {
                $this[] = $back ? array_slice($this->wArray, 0, $back) : $this->wArray;
            }
        }

        // verifico se devo creare un nuovo blocco
        if ($i === null)
            return;

        // inizio un nuovo blocco
        $this[] = $i + $back;
        $this->last_i = $i;
        $this->last_w = $w;
        $this->count_w = 1;
        $this->sameWidth = false;
        $this->wArray = [$w];
    }
}
