<fieldset>
  <legend>{{ isset($brand) ? 'Your brand brief' : 'Your contact details' }}</legend>
  <div class="brief-grid">
    <x-brief-field name="name" label="Your name" autocomplete="name" maxlength="255" required />
    <x-brief-field name="company_name" label="Brand or company" autocomplete="organization" maxlength="255" required />
    <x-brief-field name="email" label="Work email" type="email" autocomplete="email" maxlength="255" required />
    <x-brief-field name="phone" label="Phone number" type="tel" autocomplete="tel" maxlength="50" required />
  </div>
</fieldset>
@if (!empty($brand))
  <x-brief-field name="details" label="What would you like to promote?" type="textarea" rows="5" required wide placeholder="Share a product link, your audience, campaign goal and any budget or timing you have in mind." />
@else
<fieldset>
  <legend>What should your campaign achieve?</legend>
  <div class="brief-grid">
    <x-brief-field name="goal" label="Main goal" type="select" :options="[''=>'Choose a goal'] + $goals" :initial="$estimate['goal'] ?? 'not-sure'" required />
    <x-brief-field name="budget" label="Budget in USD" type="select" :options="array_combine($budgets, $budgets)" :initial="$estimate['budget'] ?? 'Not Sure Yet'" required />
    <x-brief-field name="details" label="Product and audience" type="textarea" rows="4" required wide :initial="$estimate['details'] ?? ''" placeholder="Add your product link, who it’s for and your preferred launch date." />
  </div>
</fieldset>
@endif
