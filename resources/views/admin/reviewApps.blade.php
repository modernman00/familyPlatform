@extends ('admin.base')

@section('title', 'new applications')

@section('content-title', " New Applications")

@section('content')

<div class="table-container">
    <table class="table is-bordered is-striped is-narrow is-hoverable is-fullwidth">
     <caption>Member Applications</caption>
    <thead class="has-background-primary">
        <tr class="has-text-white">
            <th>No</th>
            <th>ID</th>
            <th>Date</th>
            <th>Name</th>
            <th>Alias</th>
            <th>Spouse</th>
            <th>Father</th>
            <th>Mother</th>
            <th>Mobile</th>
            <th>Country</th>
            {{-- <th>Decision</th> --}}
            <th>Email</th>
        </tr>
    </thead>

    <tbody>
        @foreach ($result as $data )
        <tr>
            <td> {{ $no++}} </td>
             <td> {{ $data['id'] }} </td>
             {{-- application date --}}
              <td> {{ $data['created_at'] }} </td>
               <td> {{ $data['firstName']}} 
               {{ $data['lastName'] }} </td>
                 <td> {{ $data['spouse_name'] }} </td>
                  <td> {{ $data['father_name'] }} </td>
                   <td> {{ $data['mother_name'] }} </td>
                     <td> {{ $data['mobile'] }} </td>
                      <td> {{ $data['country'] }} </td>
                 <td> {{ $data['email'] }} </td>

                   <td>
                    <form method="POST" action="{{ $adminPrefix ?? '/admin' }}/reviewApps/approval" class="inline"
                          onSubmit="event.preventDefault(); const f = this; Swal.fire({title: 'Are you sure you want to approve this application?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Yes, approve it!'}).then((result) => { if (result.isConfirmed) { window.FamilyPlatformSpinner?.start(f.querySelector('button[type=submit]')); f.submit(); } });">
                        @include('csrf')
                        <input type="hidden" name="id" value="{{ $data['id'] }}">
                        <button type="submit" data-spin="true" class="button is-small is-white min-h-[44px] min-w-[44px]" data-toggle="tooltip" title="Approve">
                            <i class="far fa-thumbs-up fa-lg" style="color:#264A0A"></i>
                        </button>
                    </form>
                   </td>
                   <td>
                    <form method="POST" action="{{ $adminPrefix ?? '/admin' }}/reviewApps/decline" class="inline"
                          onSubmit="event.preventDefault(); const f = this; Swal.fire({title: 'Are you sure you want to decline this application?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Yes, decline it!'}).then((result) => { if (result.isConfirmed) { window.FamilyPlatformSpinner?.start(f.querySelector('button[type=submit]')); f.submit(); } });">
                        @include('csrf')
                        <input type="hidden" name="id" value="{{ $data['id'] }}">
                        <button type="submit" data-spin="true" class="button is-small is-white min-h-[44px] min-w-[44px]" data-toggle="tooltip" title="Decline">
                            <i class="far fa-thumbs-up fa-lg fa-rotate-180" style="color:#A21016"></i>
                        </button>
                    </form>
                   </td>
                   <td>
                    <form method="POST" action="{{ $adminPrefix ?? '/admin' }}/reviewApps/cancel" class="inline"
                          onSubmit="event.preventDefault(); const f = this; Swal.fire({title: 'Are you sure you want to cancel this application?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Yes, cancel it!'}).then((result) => { if (result.isConfirmed) { window.FamilyPlatformSpinner?.start(f.querySelector('button[type=submit]')); f.submit(); } });">
                        @include('csrf')
                        <input type="hidden" name="id" value="{{ $data['id'] }}">
                        <button type="submit" data-spin="true" class="button is-small is-white min-h-[44px] min-w-[44px]" data-toggle="tooltip" title="Cancel">
                            <i class="far fa-window-close fa-lg" style="color:#F00A0A"></i>
                        </button>
                    </form>
                   </td>
                   <td>
                    <form method="POST" action="{{ $adminPrefix ?? '/admin' }}/reviewApps/delete" class="inline"
                          onSubmit="event.preventDefault(); const f = this; Swal.fire({title: 'Are you sure you want to delete this application?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Yes, delete it!'}).then((result) => { if (result.isConfirmed) { window.FamilyPlatformSpinner?.start(f.querySelector('button[type=submit]')); f.submit(); } });">
                        @include('csrf')
                        <input type="hidden" name="id" value="{{ $data['id'] }}">
                        <button type="submit" data-spin="true" class="button is-small is-white min-h-[44px] min-w-[44px]" data-toggle="tooltip" title="Delete">
                            <i class="fas fa-trash-alt fa-lg" style="color:#F00A0A"></i>
                        </button>
                    </form>
                   </td>

        </tr>
        @endforeach




    </tbody>
    </table>


    @endsection
