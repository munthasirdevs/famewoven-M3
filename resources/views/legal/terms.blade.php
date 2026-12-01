@extends('legal.base')

@section('title', 'Terms of Service — Famewoven')
@section('description', 'Famewoven account use, intellectual property, exports, and financial record responsibilities.')
@section('legal_heading', 'Terms of Service')
@section('legal_summary', 'The operational responsibilities that apply when using Famewoven accounts, documents, and workspace tools.')

@section('legal_body')
  <section class="legal-section">
    <span class="legal-section__number">01 / Accounts</span>
    <h2>Accounts and acceptable use.</h2>
    <p>Workspace accounts are single-person identities governed by least-privilege roles. Collaborators must protect credentials, MFA authenticators, and confidentiality of downloaded exports.</p>
  </section>

  <section class="legal-section">
    <span class="legal-section__number">02 / Ownership and exports</span>
    <h2>Intellectual property and downloaded copies.</h2>
    <p>Clients retain ownership of submitted deliverables, documents, and forms. Shared links may expire and access may be revoked at any time, but copies previously downloaded offline remain outside platform recall.</p>
  </section>

  <section class="legal-section">
    <span class="legal-section__number">03 / Financial records</span>
    <h2>Accounting responsibilities.</h2>
    <p>Platform invoices and finance ledgers record verified business obligations without autonomously transferring funds or substituting for licensed local tax counsel.</p>
  </section>
@endsection
