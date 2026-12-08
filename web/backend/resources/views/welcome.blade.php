@extends('shopify-app::layouts.default')

@section('content')
    <h1>Xin chào {{ auth()->user()->name }}</h1>
@endsection