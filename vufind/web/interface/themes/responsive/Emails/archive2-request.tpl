{* Smarty removes the line break after a tag at the end of a line (including comments). Keep each {if}, {else} and {/if} on its own line so blank fields leave no gaps and lines don't run together. *}New request for a copy of materials in the Marmot Digital Archive.

Name: {$requestResult->name}

{if $requestResult->address}
Address:
{$requestResult->address}
{if $requestResult->address2}
{$requestResult->address2}
{/if}
{$requestResult->city} {$requestResult->state}, {$requestResult->zip}
{$requestResult->country}

{/if}
{if $requestResult->phone}
Phone: {$requestResult->phone}
{/if}
{if $requestResult->alternatePhone}
Alternate Phone: {$requestResult->alternatePhone}
{/if}
E-mail: {$requestResult->email}

{if $requestResult->format}
Format Requested: {$requestResult->format}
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