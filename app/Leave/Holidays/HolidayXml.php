<?php

namespace App\Leave\Holidays;

use DOMDocument;
use DOMElement;
use Illuminate\Validation\ValidationException;

class HolidayXml
{
    /** @return array<string, string> */
    public function parse(string $content): array
    {
        $document = new DOMDocument;
        if ($content === '' || ! $document->loadXML($content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null || $document->documentElement?->localName !== 'holidays'
            || $document->documentElement->namespaceURI !== null) {
            throw ValidationException::withMessages(['file' => __('Upload a valid holiday XML file with a holidays root element.')]);
        }

        $dates = [];
        foreach ($document->documentElement->childNodes as $node) {
            if ($node->nodeType === XML_COMMENT_NODE || ($node->nodeType === XML_TEXT_NODE && trim($node->textContent) === '')) {
                continue;
            }
            if (! ($node instanceof DOMElement) || $node->localName !== 'holiday' || $node->namespaceURI !== null || $node->hasChildNodes()) {
                throw ValidationException::withMessages(['file' => __('Each XML entry must be a holiday element with date and name attributes.')]);
            }

            $date = $node->getAttribute('date');
            $name = trim($node->getAttribute('name'));
            if (! preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                || $name === '' || mb_strlen($name) > 255) {
                throw ValidationException::withMessages(['file' => __('Every holiday needs a valid YYYY-MM-DD date and a name of up to 255 characters.')]);
            }
            if (isset($dates[$date])) {
                throw ValidationException::withMessages(['file' => __('The XML file contains a duplicate date.')]);
            }
            $dates[$date] = $name;
        }

        if (count($dates) < 1 || count($dates) > 1000) {
            throw ValidationException::withMessages(['file' => __('Include between 1 and 1,000 holidays in the XML file.')]);
        }

        return $dates;
    }
}
