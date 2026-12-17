@extends('layouts.public')

@section('title', 'Explore Machines — IdleMach')

@section('meta_description', 'Explore manufacturing capacity listings on IdleMach by machine name, type, company, location, status, and hourly rate.')

@section('content')
  <!-- Page introduction -->
  <section class="machines-hero" aria-labelledby="machines-title">
    <div class="container-im">
      <nav class="machine-breadcrumb" aria-label="Breadcrumb">
        <ol>
          <li><a href="{{ url('/') }}">Home</a></li>
          <li aria-current="page">Explore Machines</li>
        </ol>
      </nav>

      <div class="row g-4 g-lg-5 align-items-end">
        <div class="col-lg-8">
          <p class="eyebrow">Marketplace discovery</p>
          <h1 class="page-title" id="machines-title">
            Explore Manufacturing Capacity
          </h1>
          <p class="lead machines-intro">
            Compare machine listings by machine, type, company, location,
            status, and hourly rate.
          </p>
        </div>
      </div>
    </div>
  </section>

  <!-- Search, filters, and results -->
  <section
    class="section machines-section"
    aria-labelledby="machine-filters-title"
  >
    <div class="container-im">
      @include('marketplace.discovery')
    </div>
  </section>
@endsection
