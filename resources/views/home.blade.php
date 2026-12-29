@php
    $shopProduct = \App\Models\Product::primary();
    $shopPrice = number_format($shopProduct->sale_price_satang / 100, $shopProduct->sale_price_satang % 100 ? 2 : 0);
    $shopBasePrice = number_format($shopProduct->price_satang / 100, $shopProduct->price_satang % 100 ? 2 : 0);
@endphp
@extends('layouts.app')
@section('content')
<main>
@include('sections.section-1')
@include('sections.section-2')
@include('partials.countdown')
@include('sections.eight-demons')
@include('sections.top-skills')
@include('sections.section-5')
@include('sections.section-6')
@include('partials.directory')
@include('sections.bonus')
@include('sections.how-to-use')
@include('sections.token')
@include('sections.reviews')
@include('sections.pricing')
@include('sections.faq')
@include('sections.support')
</main>
@endsection
