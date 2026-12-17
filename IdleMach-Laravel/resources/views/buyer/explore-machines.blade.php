@extends('layouts.buyer')

@section('title', 'Explore Machines — IdleMach Buyer')

@section('meta_description', 'Search machines and compare hourly rates and schedules.')

@section('page_title', 'Explore Machines')

@section('content')
          <div class="dashboard-header">
            <div>
              <p class="eyebrow">Discover</p>
              <h1 class="dashboard-title">Explore Machines</h1>
              <p class="dashboard-subtitle">
                Search machines and compare hourly rates and schedules.
              </p>
            </div>
            <div class="dashboard-header-actions">
              <a class="btn-im btn-im-outline" href="{{ route('machines') }}">
                <i class="fa-solid fa-store" aria-hidden="true"></i>
                View marketplace
              </a>
            </div>
          </div>

          <!-- Discovery -->
          <section id="discover" aria-labelledby="discover-heading">
            <div class="dashboard-overview-head">
              <h2 class="dashboard-overview-title" id="discover-heading">
                Discover manufacturing capacity
              </h2>
            </div>

            @include('marketplace.discovery')
          </section>
@endsection
