<?php

/*
 * Copyright (c) 2026 Network International LLC (www.network.ae)
 *
 * Released under the MIT License. See LICENSE.md.
 */

namespace Opencart\System\Library\Tools;

/**
 * AftNameParser
 *
 * Name Parsing Engine for AFT (Account Funding Transaction) cross-border compliance.
 *
 * Responsible for:
 *  - Splitting Billing Name into SJ Account Owner token components:
 *      Tag 05 83  → Account Owner First Name  (max 35 bytes / AN)
 *      Tag 05 84  → Account Owner Middle Name (max 35 bytes / AN)
 *      Tag 05 85  → Account Owner Last Name   (max 35 bytes / AN)
 *
 *  - Sanitising and truncating field values for CT / SK token payloads:
 *      CT Tag 5F 03 → Sender Name        (max 30 bytes / AN)
 *      CT Tag 5F 04 → Sender Address     (max 35 bytes / AN)
 *      CT Tag 5F 0A → Recipient Name     (max 30 bytes / AN)
 *      SK Tag 57 82 → Purpose of Payment (max 12 bytes / AN)
 */
class AftNameParser
{
    /**
     * Split a full billing name into First, Middle and Last name parts
     * for the SJ Account Owner token block (Tags 05 83 / 05 84 / 05 85).
     *
     * Examples:
     *   "Collen Tirivamwe"        → ['Collen', '',       'Tirivamwe']
     *   "John Paul Jones"         → ['John',   'Paul',   'Jones']
     *   "Madonna"                 → ['Madonna','',       '']
     *   "Jean Claude Van Damme"   → ['Jean',   'Claude Van', 'Damme']
     *
     * @param  string $fullName  Billing first + last name joined as a single string.
     * @return array{0: string, 1: string, 2: string}  [firstName, middleName, lastName]
     */
    public static function splitFullName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName));

        if (!$parts || empty($parts[0])) {
            return ['', '', ''];
        }

        if (count($parts) === 1) {
            return [$parts[0], '', ''];
        }

        if (count($parts) === 2) {
            return [$parts[0], '', $parts[1]];
        }

        $firstName  = array_shift($parts);
        $lastName   = array_pop($parts);
        $middleName = implode(' ', $parts);

        return [$firstName, $middleName, $lastName];
    }

    /**
     * Sanitise and truncate a value to Visa AN (alphanumeric) format
     * for inclusion in CT / SK token payloads.
     *
     * Rules applied:
     *  1. Replace any character that is not A–Z, a–z, 0–9 or space with a space.
     *  2. Collapse consecutive whitespace to a single space.
     *  3. Trim leading/trailing spaces.
     *  4. Hard-truncate to $maxLength bytes.
     *
     * @param  string $value      Raw field value.
     * @param  int    $maxLength  Maximum byte length defined by the token tag.
     * @return string             AN-formatted, truncated value.
     */
    public static function formatValue(string $value, int $maxLength): string
    {
        $value = preg_replace('/[^A-Za-z0-9 ]/', ' ', $value);
        $value = preg_replace('/\s+/', ' ', (string) $value);

        return substr(trim($value), 0, $maxLength);
    }
}

