{{-- Point 77: the Jahresabschluss for people with "Jahresabschluss ansehen" (e.g. the tax advisor) – from the main
     menu, to look and download; deciding the figures stays on the owner's settings page. --}}
@extends('layouts.app')

@section('title', __('m-jahresabschluss::texts.title', ['year' => $year]))

@section('main_class', 'page-windows')

@section('content')
    <div class="windows" data-windows>
        <x-window :title="__('m-jahresabschluss::texts.title', ['year' => $year])" icon="calculator" kind="m-jahresabschluss" fit="medium">
            @include('m-jahresabschluss::_overview')
        </x-window>
    </div>
@endsection
