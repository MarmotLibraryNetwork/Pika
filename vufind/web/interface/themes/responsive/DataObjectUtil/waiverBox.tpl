{* Waiver confirmation: the generic label is suppressed in property.tpl so the label can sit below the waiver link *}
<div class="card">
	<div class="card-body">
		<p class="mb-2"><strong>Step 1:</strong>
			<a href="{$property.waiverUrl|escape}" target="_blank" rel="noopener">Read and sign our waiver <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
		</p>
		<label for="{$propName}" class="form-label"{if $property.description} title="{$property.description}"{/if}>
			<strong>Step 2:</strong> {$property.label}{if $property.required}<span class="required-input">*</span>{/if}
		</label>
		<input type="text" name='{$propName}' id='{$propName}' value='{$propValue|escape}'{if $property.maxLength} maxlength='{$property.maxLength}'{/if} placeholder="Initials" class="form-control w-auto{if $property.required} required{/if}"{if $property.required} aria-required="true"{/if}>
	</div>
</div>
