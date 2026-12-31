@extends('admin.layouts.master')

@section('title', 'ثبت بیمار جدید')
@section('page_title', 'ثبت بیمار جدید')
@section('page_subtitle', 'پروندهٔ بیمار جدید را در سامانه تابان بسازید')

@section('page_actions')
  <a href="{{ route('admin.patients.index') }}" class="btn btn-taban-soft">بازگشت به فهرست بیماران</a>
@endsection

@section('content')
  @include('admin.pages.patients._form', [
    'patient' => $patient,
    'genders' => $genders,
    'action' => route('admin.patients.store'),
    'method' => 'POST',
  ])
@endsection
