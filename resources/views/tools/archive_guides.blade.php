@extends('layouts.landing_layout')

@section('title', 'Family Archive Guides | FamilyPlatform')
@section('meta_description', 'Interview relatives and preserve family recipes, military memories and migration stories with themed guides.')
@section('data-page-id', 'family-archive-guides')

@section('content')
  <main class="container py-5">
    <h1 class="display-5 fw-bold">Family Archive Guides</h1>
    <p class="lead">Choose a guide for preserving recipes, military memories, migration stories and more.</p>
    <a class="d-inline-flex align-items-center mb-4" style="min-height: 44px;" href="/memory-prompts">Generate questions in the Oral History Studio</a>
    <div class="row g-3">
      @foreach($guides as $guide)
        <article class="col-12 col-md-6 col-lg-4">
          <div class="card h-100 p-4">
            <p class="small text-secondary mb-2">{{ $guide['category'] }} · {{ $guide['read_time'] }}</p>
            <h2 class="h5">
              <a class="d-inline-flex align-items-center" style="min-height: 44px; overflow-wrap: anywhere;" href="/prompts/{{ rawurlencode($guide['slug']) }}">{{ $guide['title'] }}</a>
            </h2>
            <p class="mb-0">{{ $guide['meta_description'] }}</p>
          </div>
        </article>
      @endforeach
    </div>
  </main>
@endsection
