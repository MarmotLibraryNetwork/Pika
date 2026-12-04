New request for a copy of materials in the Local Digital Archive.

Name: {$requestResult->name}

{if $requestResult->address}
Address:
{$requestResult->address}
{if $requestResult->address2}
{$requestResult->address2}
{/if}{$requestResult->city} {$requestResult->state}, {$requestResult->zip}
{$requestResult->country}

{/if}
{if $requestResult->phone}Phone: {$requestResult->phone}{/if}
{if $requestResult->alternatePhone}Alternate Phone: {$requestResult->alternatePhone}{/if}

E-mail: {$requestResult->email}

{if $requestResults->format}Format Requested: {$requestResult->format}{/if}
Purpose:
{$requestResult->purpose}

Object Requested:
{if $requestedObject}
{$requestedObject->getTitle()}
{else}
Could not load the requested object.  Pid is {$requestResult->getUniqueID()}
{/if}