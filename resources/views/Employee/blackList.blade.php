@extends('layouts.app')

@section('content')
<main>
    <div class="page-header shadow">
            <div class="container-fluid d-none d-sm-block shadow">
            @include('layouts.employee_nav_bar')
            </div>
            <div class="container-fluid">
                <div class="page-header-content py-3 px-2">
                    <h1 class="page-header-title ">
                        <div class="page-header-icon"><i class="fa-light fa-users-gear"></i></div>
                        <span>Employee Black List</span>
                    </h1>
                </div>
            </div>
    </div>    
    <div class="container-fluid mt-2 p-0 p-2">
        <div class="card mb-2">
            <div class="card-body p-0 p-2">
                <div class="row">
                    <div class="col-12">
                        <hr class="border-dark">
                    </div>
                    <div class="col-md-12">
                        <button class="btn btn-warning btn-sm filter-btn float-right px-3" type="button"
                            data-toggle="offcanvas" data-target="#offcanvasRight"
                            aria-controls="offcanvasRight"><i class="fas fa-filter mr-1"></i> Filter
                            Options</button>
                    </div><br><br>
                    <div class="col-12">
                        <div class="center-block fix-width scroll-inner">
                        <table class="table table-striped table-bordered table-sm small nowrap" style="width: 100%" id="emptable">
                            <thead>
                                <tr>
                                    <th>EMP ID</th>
                                    <th>NAME</th>
                                    <th>NIC NO</th>
                                    <th>COMPANY</th>
                                    <th>DEPARTMENT</th>
                                    <th>JOIN DATE</th>
                                    <th>REASON</th>
                                    <th>RESIGN DATE</th>
                                    <th class="text-center">STATUS</th>
                                    <th class="text-right">ACTION</th>
                                    <th class="d-none">ID</th>
                                    <th class="d-none">EMPNAME</th>
                                    <th class="d-none">CALLING</th>
                                </tr>
                            </thead>
                            <tbody>
                            </tbody>
                        </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasRight" aria-labelledby="offcanvasRightLabel">
            <div class="offcanvas-header">
                <h2 class="offcanvas-title font-weight-bolder" id="offcanvasRightLabel">Records Filter Options</h2>
                <button type="button" class="btn-close" data-dismiss="offcanvas" aria-label="Close">
                    <span aria-hidden="true" class="h1 font-weight-bolder">&times;</span>
                </button>
            </div>
            <div class="offcanvas-body">
                <ul class="list-unstyled">
                    <form class="form-horizontal" id="formFilter">
                        <li class="mb-2">
                            <div class="col-md-12">
                                <label class="small font-weight-bolder text-dark">Company</label>
                                <select name="company" id="company_f" class="form-control form-control-sm">
                                </select>
                            </div>
                        </li>
                        <li class="mb-2">
                            <div class="col-md-12">
                                <label class="small font-weight-bolder text-dark">Department</label>
                                <select name="department" id="department_f" class="form-control form-control-sm">
                                </select>
                            </div>
                        </li>
                        <li class="mb-2">
                            <div class="col-md-12">
                                <label class="small font-weight-bolder text-dark">Location</label>
                                <select name="location" id="location_f" class="form-control form-control-sm">
                                </select>
                            </div>
                        </li>
                        <li class="mb-2">
                            <div class="col-md-12">
                                <label class="small font-weight-bolder text-dark">Employee</label>
                                <select name="employee" id="employee_f" class="form-control form-control-sm">
                                </select>
                            </div>
                        </li>
                        <li class="mb-2">
                            <div class="col-md-12">
                                <label class="small font-weight-bolder text-dark"> From Date </label>
                                    <input type="date" id="from_date" name="from_date" class="form-control form-control-sm" placeholder="yyyy-mm-dd">
                            </div>
                        </li>
                        <li class="mb-2">
                            <div class="col-md-12">
                                <label class="small font-weight-bolder text-dark"> To Date</label>
                                    <input type="date" id="to_date" name="to_date" class="form-control form-control-sm"  placeholder="yyyy-mm-dd">
                            </div>
                        </li>
                        <li>
                            <div class="col-md-12 d-flex justify-content-between">
                                <button type="button" class="btn btn-danger btn-sm filter-btn px-3" id="btn-reset">
                                    <i class="fas fa-redo mr-1"></i> Reset
                                </button>
                                <button type="submit" class="btn btn-primary btn-sm filter-btn px-3" id="btn-filter">
                                    <i class="fas fa-search mr-2"></i>Search
                                </button>
                            </div>
                        </li>
                    </form>
                </ul>
            </div>
        </div>

    </div>
    <!-- Modal Area End -->
</main>
@endsection
@section('script')
<script>
$(document).ready(function () {

    $('#employee_menu_link').addClass('active');
    $('#employee_menu_link_icon').addClass('active');
    $('#employeeblack').addClass('navbtnactive');

    let company_f = $('#company_f');
    let department_f = $('#department_f');
    let employee_f = $('#employee_f');
    let location_f = $('#location_f');

    company_f.select2({
        placeholder: 'Select a Company',
        width: '100%',
        allowClear: true,
        ajax: {
            url: '{{url("company_list_sel2")}}',
            dataType: 'json',
            data: function(params) {
                return {
                    term: params.term || '',
                    page: params.page || 1
                }
            },
            cache: true
        }
    });

    department_f.select2({
        placeholder: 'Select a Department',
        width: '100%',
        allowClear: true,
        ajax: {
            url: '{{url("department_list_sel2")}}',
            dataType: 'json',
            data: function(params) {
                return {
                    term: params.term || '',
                    page: params.page || 1,
                    company: company_f.val(),
                    location: location_f.val()
                }
            },
            cache: true
        }
    });

    employee_f.select2({
        placeholder: 'Select a Employee',
        width: '100%',
        allowClear: true,
        ajax: {
            url: '{{url("employee_list_sel2")}}',
            dataType: 'json',
            data: function(params) {
                return {
                    term: params.term || '',
                    page: params.page || 1,
                    company: company_f.val(),
                    location: location_f.val(),
                    department: department_f.val()
                }
            },
            cache: true
        }
    });

    location_f.select2({
        placeholder: 'Select Location',
        width: '100%',
        allowClear: true,
        ajax: {
            url: '{{url("location_list_sel2")}}',
            dataType: 'json',
            data: function(params) {
                return {
                    term: params.term || '',
                    page: params.page || 1,
                    company: company_f.val(),
                }
            },
            cache: true
        }
    });

    function load_dt(company, department, employee, location, from_date, to_date){
        $('#emptable').DataTable({
            "destroy": true,
            "processing": true,
            "serverSide": true,
            dom: "<'row'<'col-sm-4 mb-sm-0 mb-2'B><'col-sm-2'l><'col-sm-6'f>>" + "<'row'<'col-sm-12'tr>>" +
                "<'row'<'col-sm-5'i><'col-sm-7'p>>",
            "buttons": [{
                    extend: 'csv',
                    className: 'btn btn-success btn-sm',
                    title: 'Employee Details',
                    text: '<i class="fas fa-file-csv mr-2"></i> CSV',
                },
                { 
                    extend: 'pdf', 
                    className: 'btn btn-danger btn-sm', 
                    title: 'Employee Details', 
                    text: '<i class="fas fa-file-pdf mr-2"></i> PDF',
                    orientation: 'landscape', 
                    pageSize: 'legal', 
                    customize: function(doc) {
                        doc.content[1].table.widths = Array(doc.content[1].table.body[0].length + 1).join('*').split('');
                    }
                },
                {
                    extend: 'print',
                    title: 'Employee Details',
                    className: 'btn btn-primary btn-sm',
                    text: '<i class="fas fa-print mr-2"></i> Print',
                    customize: function(win) {
                        $(win.document.body).find('table')
                            .addClass('compact')
                            .css('font-size', 'inherit');
                    },
                },
            ],
            "order": [
                [0, "desc"]
            ],
            ajax: {
                url: scripturl + "/employee_black_list.php",
                type: "POST",
                data: {
                    company: company,
                    department: department,
                    employee: employee,
                    location: location,
                    from_date: from_date,
                    to_date: to_date
                },
            },
            columns: [
                {
                    "targets": -1,
                    "className": '',
                    "data": 'emp_id',
                    "name": 'emp_id',
                    "render": function(data, type, full) {
                        var linkColor = full['is_resigned'] == 1 ? 'style="color: red;"' : '';
                        return '<a href="viewEmployee/'+full['id']+'" '+linkColor+'>'+data+'</a>';
                    }
                },
                {
                    "targets": -1,
                    "className": '',
                    "data": 'employee_display', 
                    "name": 'employee_display',
                    "render": function(data, type, full) {
                        var linkColor = full['is_resigned'] == 1 ? 'style="color: red;"' : '';
                        return '<a href="viewEmployee/'+full['id']+'" '+linkColor+'>'+(data || '')+'</a>';
                    }
                },
                { 
                    data: 'emp_national_id', 
                    name: 'emp_national_id'
                },
                { 
                    data: 'company', 
                    name: 'company'
                },
                { 
                    data: 'department', 
                    name: 'department'
                },
                { 
                    data: 'emp_join_date', 
                    name: 'emp_join_date'
                },
                { 
                    data: 'resignation_remark', 
                    name: 'resignation_remark'
                },
                { 
                    data: 'resignation_date', 
                    name: 'resignation_date'
                },
                {
                    "targets": -1,
                    "className": 'text-center',
                    "data": 'emp_status',
                    "name": 'emp_status',
                    "render": function(data, type, full) {
                        if (full['is_resigned'] == 1) {
                            return '<span class="text-danger">Resigned</span>';
                        } else {
                            return '<span class="text-success">'+full['emp_status']+'</span>';
                        }
                    }
                },
                {
                    data: 'id',
                    name: 'action',
                    className: 'text-right',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row) {
                        var is_resigned = row.is_resigned;
                        var buttons = '';

                        if (is_resigned == 2) {
                            buttons += '<button style="margin:1px;" data-toggle="tooltip" data-placement="bottom" title="Remove Blacklisted Employee" class="btn btn-success btn-sm addemployee" id="' + row.emp_id + '" name="' + (row.emp_name_with_initial || '') + '" emp_company="' + row.emp_company + '"><i class="fas fa-exchange-alt"></i></button>';
                        }
                        return buttons;
                    }
                },
                { data: 'id', name: 'id' , visible: false},
                { data: "emp_name_with_initial", 
                name: "emp_name_with_initial", 
                visible: false
                },
                {   data: "calling_name",
                    name: "calling_name", 
                    visible: false
                },
            ],
            order: [[0, "asc"]],
            drawCallback: function(settings) {
                $('[data-toggle="tooltip"]').tooltip();
            },
            destroy: true
        });
    }    

    load_dt('', '', '', '', '', '');

    $('#from_date').on('change', function() {
        let fromDate = $(this).val();
        $('#to_date').attr('min', fromDate); 
    });

    $('#to_date').on('change', function() {
        let toDate = $(this).val();
        $('#from_date').attr('max', toDate); 
    });

    $('#formFilter').on('submit',function(e) {
        e.preventDefault();
        let company = $('#company_f').val();
        let department = $('#department_f').val();
        let employee = $('#employee_f').val();
        let location = $('#location_f').val();
        let from_date = $('#from_date').val();
        let to_date = $('#to_date').val();

        load_dt(company, department, employee, location, from_date, to_date);
    });

    document.getElementById('btn-reset').addEventListener('click', function() {
            document.getElementById('formFilter').reset();

            $('#company_f').val('').trigger('change');   
            $('#location_f').val('').trigger('change');
            $('#department_f').val('').trigger('change');
            $('#employee_f').val('').trigger('change');
            $('#from_date').val('');                     
            $('#to_date').val('');                       

            load_dt('', '', '', '', '', '');
        });

    var user_id;

    // remove from black list
    $(document).on('click', '.addemployee', async function () {
        var emp_id = $(this).attr('id');
        var r = await Otherconfirmation("You want to remove this employee from the black list? ");
        if (r == true) {
            $.ajax({
                url: "{{ route('removeBlacklistedEmp') }}",
                type: 'POST',
                dataType: 'json',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: { emp_id: emp_id },
                success: function (data) {
                    if (data.success) {
                        const actionObj = {
                            icon: 'fas fa-exchange-alt',
                            title: '',
                            message: data.message,
                            url: '',
                            target: '_blank',
                            type: 'success'
                        };
                        actionreload(JSON.stringify(actionObj, null, 2));
                    }
                },
                error: function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'An unexpected error occurred.';
                    alert(msg);
                }
            });
        }
    });



});

</script>

@endsection
