<?php

namespace Boajr\PDF\Objects;

use Boajr\PDF\Parser\PDFObjectDictionary;
use Boajr\PDF\PDFException;


/**
 * Classe che rappresenta un font dictionary come specificato nel file ISO_32000-2-2020_sponsored.pdf
 * 
 * I riferimenti sono per i vari subtype sono:
 * - Type 0         - pagina 341
 *   - CIDFontType0 - 
 *   - CIDFontType2 - 
 * - Type 1         - pagina 313
 *   - MMType1      - pagina 315 (Multiple master fonts)
 *   - TrueType     - pagina 316 (TrueType fonts)
 * 
 * 
 * 
 * 
 * 
 *  dei suoi subtype come specificato
 * a pagina 341
 * (SubType Type0), 313 (SubType Type1), 317 (SubType Type3) e 330 (CIDFont
 * Type) del pdf 2.0
 */
class FontDictionary extends BaseDictionary
{
    private ?InternalFont $internalFont = null;
    private bool $oneByteFont = true;
    private ?array $decodingMap = null;
    private bool $isSymbolic = false;


    private function setSubType(string $subType)
    {
        $this->entryList = [];

        $this->addEntry('Type', Entry::NAME, true, true, 1000);

        switch ($subType) {
            case 'Type0':   // il Type0 esiste dal pdf 1.2, per questo ho messo 1002 come versione minima di tutto
                $this->addEntry('Subtype', Entry::NAME, true, true, 1002);
                $this->addEntry('BaseFont', Entry::NAME, true, true, 1002);
                $this->addEntry('Encoding', [Entry::DICTIONARY => EncodingStream::class, Entry::NAME], false, [Entry::STREAM => false, Entry::NAME => true], 1002);
                $this->addEntry('DescendantFonts', [Entry::ARRAY => FontDictionary_DescendantFontsArray::class], true, true, 1002);
                $this->addEntry('ToUnicode', [Entry::STREAM => FontDictionary_ToUnicodeCMapStream::class], false, false, 1002);
                return;

            case 'Type1':
            case 'MMType1':
            case 'TrueType':
                $this->addEntry('Subtype', Entry::NAME, true, true, 1000);
                //$this->addEntry('Name', Entry::NAME, false, true, 1000, 2000);
                $this->addEntry('Name', Entry::NAME, false, true, 1000, 1001); // ho messo 1001 e non 2000 perché non serve salvare il valore dal pdf 1.1 in poi
                $this->addEntry('BaseFont', Entry::NAME, true, true, 1000);
                $this->addEntry('FirstChar', Entry::INTEGER, false, true, 1000);
                $this->addEntry('LastChar', Entry::INTEGER, false, true, 1000);
                $this->addEntry('Widths', [Entry::ARRAY => FontDictionary_WidthsArray::class], false, false, 1000);
                $this->addEntry('FontDescriptor', [Entry::DICTIONARY => FontDescriptorDictionary::class], false, false, 1000);
                $this->addEntry('Encoding', [Entry::DICTIONARY => EncodingDictionary::class, Entry::NAME], false, true, 1000);
                $this->addEntry('ToUnicode', [Entry::STREAM => FontDictionary_ToUnicodeCMapStream::class], false, false, 1002);
                return;

                //case 'Type3':
                //    $this->addEntry('Subtype', Entry::NAME, true, true, 1000);
                //    $this->addEntry('Name', Entry::NAME, false, true, 1000);
                //    $this->addEntry('FontBBox', Entry::RECTANGLE, true, true, 1000);
                //    $this->addEntry('FontMatrix', [Entry::ARRAY => 'Matrix'], false, true, 1000);
                //    //$this->addEntry('CharProcs', Entry::NAME, false, true, 1000);
                //    $this->addEntry('Encoding', [Entry::DICTIONARY => 'EncodingDictionary'], true, true, 1000);
                //    $this->addEntry('FirstChar', Entry::INTEGER, false, true, 1000);
                //    $this->addEntry('LastChar', Entry::INTEGER, false, true, 1000);
                //    $this->addEntry('Widths', [Entry::ARRAY => 'Font_WidthsArray'], false, false, 1000);
                //    $this->addEntry('FontDescriptor', [Entry::DICTIONARY => 'FontDescriptorDictionary'], false, false, 1000);
                //    $this->addEntry('Resources', [Entry::DICTIONARY => 'ResourcesDictionary'], false, true, 1002);
                //    $this->addEntry('ToUnicode', [Entry::STREAM => 'Font_CMapStream'], false, false, 1002);
                //    break;

            case 'CIDFontType0':   // il CIDFontType0 esiste dal pdf 1.2, per questo ho messo 1002 come versione minima di tutto
            case 'CIDFontType2':   // il CIDFontType2 esiste dal pdf 1.2, per questo ho messo 1002 come versione minima di tutto
                $this->addEntry('Subtype', Entry::NAME, true, true, 1002);
                $this->addEntry('BaseFont', Entry::NAME, true, true, 1002);
                $this->addEntry('CIDSystemInfo', [Entry::DICTIONARY => FontDictionary_CIDSystemInfoDictionary::class], true, true, 1002);
                $this->addEntry('FontDescriptor', [Entry::DICTIONARY => FontDescriptorDictionary::class], true, false, 1002);
                $this->addEntry('DW', Entry::NUMBER, false, true, 1002);
                $this->addEntry('W', [Entry::ARRAY => FontDictionary_CIDWidthsArray::class], false, true, 1002);
                //$this->addEntry('DW2', Entry::ARRAY, false, true, 1002);
                //$this->addEntry('W2', Entry::ARRAY, false, true, 1002);
                $this->addEntry('CIDToGIDMap', [Entry::STREAM => FontDictionary_CIDToGIDMapStream::class, Entry::NAME], false, [Entry::STREAM => false, Entry::NAME => true], 1002);
                return;
        }

        throw new PDFException('unknown font SubType: ' . $subType);
    }

    public function __construct(InternalState $internalState, PDFObjectDictionary|string $src)
    {
        $this->internalState = $internalState;
        if ($src instanceof PDFObjectDictionary) {
            $this->setSubType($src['Subtype']->GetFinalValue());
            $src->SetLinkedObject($this);
            $this->setData($src);
        } else {
            $this->setSubType($src);
            $this->Type = 'Font';
            $this->Subtype = $src;
        }
    }

    public function toInternalFont(): InternalFont
    {
        if (!$this->internalFont) {

            echo '***** To internalFont' . PHP_EOL;
            
            switch ($this->Subtype) {
                case 'Type0':
                    if (!$this->DescendantFonts || count($this->DescendantFonts) <= 0)
                        throw new PDFException('A Type0 font needs a descendant font.');

                    $this->oneByteFont = false;

                    $df = $this->DescendantFonts[0];
                    if ($df->Subtype == 'CIDFontType0') {
                        throw new PDFException('***** TODO: gestione dei CIDFontType0. *****');
                    } elseif ($df->Subtype == 'CIDFontType2') {
                        $fontFile = $df->FontDescriptor->FontFile2 ?: $df->FontDescriptor->FontFile3;
                        $font = $fontFile->getFontObject($this);

                        // creo la mappa per convertire i glifi in caratteri utf-8
                        if ($df->CIDToGIDMap instanceof FontDictionary_CIDToGIDMapStream) {
                            $this->decodingMap = $df->CIDToGIDMap->getCIDToUTF8Map($font);
                        } else {
                        $this->decodingMap = $font->readTable('cmap')->getGIDToUTF8Map();
                        }

                        $this->internalFont = InternalFont::createFromEmbedded($this->internalState, $font);
                    }

                    unset($this->Encoding);
                    unset($this->DescendantFonts);
                    unset($this->ToUnicode);
                    break;

                case 'Type1':
                case 'MMType1':
                case 'TrueType':
                    $this->oneByteFont = true;

                    if ($this->Subtype !== 'TrueType') {
                        if (InternalFont::isStandard14Font($this->BaseFont)) {
                            $this->internalFont = InternalFont::createStandard14Font($this->internalState, $this->BaseFont);
                            $this->isSymbolic = in_array($this->BaseFont, ['Symbol', 'ZapfDingbats']);
                        } else {
                            if (!$this->FontDescriptor)
                                throw new PDFException('A non standard 14 font needs a FontDescription dictionary.');
                            throw new PDFException('***** TODO: gestire i font Type1 non standard 14. *****');
                        }
                    } else {
                        if (!$this->FontDescriptor)
                            throw new PDFException('A TrueType font needs a FontDescription dictionary.');
                        $fontFile = $this->FontDescriptor->FontFile2 ?: $this->FontDescriptor->FontFile3;
                        $this->internalFont = InternalFont::createFromEmbedded($this->internalState, $fontFile->getFontObject($this));

                        $this->isSymbolic = ($this->FontDescriptor->Flags & 4) != 0;
                    }

                    if (!$this->isSymbolic)
                        $this->decodingMap = $this->Encoding instanceof EncodingDictionary ?
                            $this->Encoding->getDecodingArray() : (EncodingDictionary::decodeOneByte[$this->Encoding ?: 'StandardEncoding']);

                    unset($this->Widths);
                    unset($this->FontDescriptor);
                    unset($this->Encoding);
                    unset($this->ToUnicode);
                    break;
            }
        }

        if (!$this->internalFont)
            throw new PDFException('***** TODO: manca la gestione dei font ' . $this->Subtype . ' *****');

        return $this->internalFont;
    }

    public function decodeString(string $text): string
    {
        // se la stringa è una stringa di simboli, non converto nulla
        if ($this->isSymbolic)
            return $this->toInternalFont()->addUsedChars($text);

        if ($this->oneByteFont)
            return $this->toInternalFont()->decodeOneByte($text, $this->decodingMap);

        return $this->toInternalFont()->decodeTwoByte($text, $this->decodingMap);
    }
}
