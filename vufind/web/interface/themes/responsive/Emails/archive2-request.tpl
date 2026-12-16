New request for a copy of materials in the Marmot Digital Archive.

Name: {$requestResult->name}

{if $requestResult->address}
Address:
{$requestResult->address}
{if $requestResult->address2}
{$requestResult->address2}
{/if}{$requestResult->city} {$requestResult->state}, {$requestResult->zip}
{$requestResult->country}

{/if}
{if $requestResult->phone}Phone: {$requestResult->phone}{*Ensure line return when populated*}
{/if}
{if $requestResult->alternatePhone}Alternate Phone: {$requestResult->alternatePhone}{/if}

E-mail: {$requestResult->email}

{if $requestResult->format}Format Requested: {$requestResult->format}{*Ensure line return when populated*}
{/if}
Purpose:
{$requestResult->purpose}

Object Requested:
{if $requestedObject}
{$requestedObject->getTitle()}
NID is {$requestResult->nid}
{else}
Could not load the requested object.  NID is {$requestResult->nid}
{/if}