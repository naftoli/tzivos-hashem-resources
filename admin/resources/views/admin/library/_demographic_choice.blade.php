<fieldset class="demos">
    <legend>For which demographic</legend>
    @foreach (\App\Models\CampaignDemographic::CHOICES as $choice)
        <label><input type="checkbox" name="demographics[]" value="{{ $choice }}" @checked(in_array($choice, $selected, true))> {{ $choice }}</label>
    @endforeach
</fieldset>
