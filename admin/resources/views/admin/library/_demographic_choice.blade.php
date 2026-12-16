@php($on = \App\Models\CampaignDemographic::editable())
<fieldset class="demos{{ $on ? '' : ' is-off' }}" @disabled(! $on)>
    <legend>For which demographic</legend>
    @foreach (\App\Models\CampaignDemographic::CHOICES as $choice)
        <label><input type="checkbox" name="demographics[]" value="{{ $choice }}" @disabled(! $on) @checked(in_array($choice, $selected, true))> {{ $choice }}</label>
    @endforeach
</fieldset>
