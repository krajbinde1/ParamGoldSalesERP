<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Letterhead used on printed accounting documents
    |--------------------------------------------------------------------------
    |
    | Name defaults to the legal name already used on customer bill messages.
    | Address, GSTIN, state, and logo stay empty until configured. Printed
    | documents show those fields as unavailable rather than inventing them.
    |
    */

    'legal_name' => env('COMPANY_LEGAL_NAME', 'ParamGold Agritech Pvt. Ltd.'),

    'address' => env('COMPANY_ADDRESS'),

    'gstin' => env('COMPANY_GSTIN'),

    /*
    | Compared with the dealer state only when both are present, to choose
    | CGST+SGST or IGST. Blank keeps the existing sales-document split
    | (CGST and SGST).
    */
    'state' => env('COMPANY_STATE'),

    /*
    | Public-relative path (images/company-logo.png) or an absolute file path.
    */
    'logo' => env('COMPANY_LOGO'),

];
