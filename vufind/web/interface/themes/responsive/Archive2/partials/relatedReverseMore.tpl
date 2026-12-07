{* Overflow line for a related panel: reverse links beyond the Pika-JSON item cap. Params: more, singular, plural. *}
{if !empty($more)}
	<p class="related-reverse-more">&hellip;and {$more|number_format} more {if $more == 1}{$singular} links{else}{$plural} link{/if} to this {$vocabulary_label|lower|escape}.</p>
{/if}