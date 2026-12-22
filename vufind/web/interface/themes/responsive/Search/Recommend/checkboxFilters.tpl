{* Checkbox filters*}
{*TODO: Ticking a box reloads the results immediately without telling the user beforehand, which fails
   WCAG 2.1 3.2.2 (On Input). Add visible text above the boxes, such as "Selecting a box updates the results". *}
{foreach from=$checkboxFilters key=field item=current}
	<div class="form-check"{if $recordCount < 1 && !$current.selected} style="display: none;"{/if}>
		<input type="checkbox" class="form-check-input" id="checkboxFilter_{$field|escape}" name="filter[]" value="{$current.filter|escape}"
		       {if $current.selected}checked="checked"{/if}
		       onclick="document.location.href='{$current.toggleUrl|escape}';">
		<label class="form-check-label" for="checkboxFilter_{$field|escape}">{translate text=$current.desc}</label>
	</div>
{/foreach}