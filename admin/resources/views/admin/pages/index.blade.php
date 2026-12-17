@extends('layouts.admin')

@section('title', 'Pages | Resources Admin')
@section('page-title', 'Site pages')

@section('content')
    <div class="card">
        <div class="card-head"><h2>Site pages</h2><span class="sub">{{ $site->name }}: the site's page content. Pick a page to see and edit its parts, or add a new page.</span></div>
        <div class="card-body" style="padding-top:6px">
            <form method="POST" action="{{ route('admin.pages.store') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin:0 0 16px">
                @csrf
                <div><label for="pageName" style="display:block;font-size:12px;color:#7e8299;margin-bottom:4px">Name</label><input type="text" id="pageName" name="name" maxlength="120" required value="{{ old('name') }}" style="height:38px;padding:0 10px;border:1px solid #e4e6ef;border-radius:6px;font:inherit"></div>
                <div><label for="pageLine" style="display:block;font-size:12px;color:#7e8299;margin-bottom:4px">Line under the name</label><input type="text" id="pageLine" name="description" maxlength="200" value="{{ old('description') }}" placeholder="Optional" size="36" style="height:38px;padding:0 10px;border:1px solid #e4e6ef;border-radius:6px;font:inherit"></div>
                <button type="submit" class="btn">Add page</button>
            </form>
            @if ($pages->isEmpty())
                <div class="empty-state" style="padding:28px 6px;color:#5e6278">
                    <h3 style="margin:0 0 6px;color:#181c32">Pages not imported yet</h3>
                    <p style="margin:0">{{ $site->name }} is set up in the admin, but its pages haven't been brought in yet. Each site's pages are imported once from the site's code (<code>php artisan resources:import-pages &lt;folder&gt; --site={{ $site->slug }}</code>). After that they show up here to edit.</p>
                </div>
            @else
                <table class="tbl">
                    <thead>
                        <tr><th>Page</th><th class="num">Parts</th><th>Last imported</th><th class="num"></th></tr>
                        <tr class="filters"><td><input data-col="0" placeholder="Page"></td><td></td><td></td><td></td></tr>
                    </thead>
                    <tbody>
                    @foreach ($pages as $page)
                        <tr class="row">
                            <td class="primary"><a href="{{ route('admin.pages.show', $page) }}">{{ \App\Support\SitePages::label($page) }}</a></td>
                            <td class="num">{{ $page->blocks_count }}</td>
                            <td>{{ optional($page->imported_at)->format('M j, Y g:i A') }}</td>
                            <td class="acts">
                                @if (\App\Support\SitePages::is($page->slug))
                                    <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" style="display:inline" data-ask="Remove “{{ \App\Support\SitePages::label($page) }}” from the site?" onsubmit="return confirm(this.dataset.ask)">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn light">Remove</button>
                                    </form>
                                @endif
                                <a class="act" href="{{ route('admin.pages.show', $page) }}" title="Open"><svg viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg></a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
