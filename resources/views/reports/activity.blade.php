@extends('reports.layout')
@section('report')
<x-chart name="activity" :title="__('report.chart_activity')" />
<x-chart name="minutes" :title="__('report.chart_minutes')" />
@endsection
