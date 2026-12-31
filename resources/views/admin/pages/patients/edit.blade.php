@extends('admin.layouts.master')

@section('title', 'ویرایش بیمار')
@section('page_title', 'ویرایش پرونده بیمار')
@section('page_subtitle', $patient->first_name . ' ' . $patient->last_name)

@section('page_actions')
  <a href="{{ route('admin.patients.show', $patient) }}" class="btn btn-taban-soft">بازگشت به پروندهٔ بیمار</a>
@endsection

@section('content')
  @include('admin.pages.patients._form', [
    'patient' => $patient,
    'genders' => $genders,
    'action' => route('admin.patients.update', $patient),
    'method' => 'PATCH',
  ])
@endsection
