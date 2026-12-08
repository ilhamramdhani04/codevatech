@if($errors->any())
    <div class="st-errors" role="alert" data-service-errors>
        <strong>Data belum dapat disimpan.</strong>
        <ul>
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
