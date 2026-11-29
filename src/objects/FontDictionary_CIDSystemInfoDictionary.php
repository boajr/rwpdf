<?php

namespace Boajr\PDF\Objects;

use Boajr\PDF\Parser\PDFObjectDictionary;


/**
 * Classe che rappresenta un font descriptor dictionary come specificato a pagina 343 e 348 del file
 * ISO_32000-2-2020_sponsored.pdf
 */
class FontDictionary_CIDSystemInfoDictionary extends BaseDictionary
{
    public function __construct(InternalState $internalState, ?PDFObjectDictionary $src = null)
    {
        $this->internalState = $internalState;

        $this->addEntry('Registry', Entry::TEXT_STRING, true, true, 1000);
        $this->addEntry('Ordering', Entry::TEXT_STRING, true, true, 1000);
        $this->addEntry('Supplement', Entry::INTEGER, true, true, 1000);

        if ($src) {
            $src->SetLinkedObject($this);
            $this->setData($src);
        } else {
            $this->Registry = 'Adobe';
            $this->Ordering = 'UCS';
            $this->Supplement = 0;
        }
    }
}
