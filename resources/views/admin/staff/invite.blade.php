@extends('admin.layouts.app')

@section('title', 'Invite Staff')
@section('header_title', 'Invite Staff Member')

@section('content')
<div class="max-w-xl mx-auto rounded-3xl bg-[#0E120C] border border-white/10 p-6 text-[#F2F5EC] space-y-5">
  <h2 class="text-xl font-bold">Invite a team member</h2>

  <p class="text-sm text-[#9AA391]">After they accept, open their entry in the staff directory to set a job title and page access.</p>
  @if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
  <form method="POST" action="{{ route('admin.staff.store-invite') }}" class="space-y-4">
    @csrf
    <div>
      <label for="invite-name" class="block text-xs font-mono text-[#9AA391] mb-1">Full Name</label>
      <input id="invite-name" type="text" name="name" required class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm">
    </div>
    <div>
      <label for="invite-email" class="block text-xs font-mono text-[#9AA391] mb-1">Email</label>
      <input id="invite-email" type="email" name="email" required class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm">
    </div>
    <div>
      <label for="invite-role" class="block text-xs font-mono text-[#9AA391] mb-1">Role</label>
      <select id="invite-role" name="role" required class="w-full px-3 py-2 rounded-xl bg-[#080A07] border border-white/20 text-sm">
        @foreach ($roles as $key => $label)
          <option value="{{ $key }}">{{ $label }}</option>
        @endforeach
      </select>
    </div>
    <div class="flex items-center justify-between pt-2">
      <a href="{{ route('admin.staff.index') }}" class="text-xs font-mono text-[#9AA391]">Back to directory</a>
      <button type="submit" class="px-5 py-2 rounded-full bg-[#D4F54F] text-[#080A07] font-mono text-xs font-bold uppercase">Send Invitation</button>
    </div>
  </form>
</div>
@endsection
