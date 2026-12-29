<?php $page_stitle = 'Report on Employee O.T. Hours - Multi Offset'; ?>
@extends('layouts.app')

@section('content')

    <main>

        <div class="page-header shadow">
             <div class="container-fluid d-none d-sm-block shadow">
                   @include('layouts.attendant&leave_nav_bar')
             </div>
             <div class="container-fluid">
                 <div class="page-header-content py-3 px-2">
                     <h1 class="page-header-title ">
                         <div class="page-header-icon"><i class="fa-light fa-calendar-pen"></i></div>
                         <span>Approved OT</span>
                     </h1>
                 </div>
             </div>
         </div>

        <div class="container-fluid mt-2 p-0 p-2">
            <div class="card">
                <div class="card-body p-0 p-2">
                     <div class="col-12">
                         <div class="center-block fix-width scroll-inner">
                            <div class="col-md-12">
                                <button class="btn btn-warning btn-sm filter-btn float-right px-3" type="button"
                                    data-toggle="offcanvas" data-target="#offcanvasRight"
                                    aria-controls="offcanvasRight"><i class="fas fa-filter mr-1"></i> Filter
                                    Options</button>
                            </div><br><br>
                        <div class="col-12">
                            <hr class="border-dark">
                        </div>
                             <div class="daily_table">
                                 <div class="row align-items-center mb-2">
                                    <div class="col-6">
                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input" id="selectAllOt">
                                            <label class="form-check-label" for="selectAllOt">Select All Records</label>
                                        </div>
                                    </div>
                                    <div class="col-6 text-right">
                                        <button type="button" id="delete_selected" class="btn btn-danger btn-sm px-3">
                                            <i class="far fa-trash-alt mr-1"></i> Delete Selected
                                        </button>
                                    </div>
                                </div>
                                 <table class="table table-striped table-bordered table-sm small nowrap w-100" id="ot_report_dt">
                                     <thead>
                                         <tr id="dt_head">
                                         </tr>
                                     </thead>
                                     <tbody>
                                     </tbody>
                                 </table>
                             </div>
                             <div class="month_table">
                                 <table class="table table-striped table-bordered table-sm small nowrap w-100"
                                     id="ot_report_monthly_dt">
                                     <thead>
                                         <tr id="dt_head_month">
                                         </tr>
                                     </thead>
                                     <tbody>
                                     </tbody>
                                 </table>
                             </div>

                         </div>
                     </div>
                    {{ csrf_field() }}
                </div>
            </div>
            @include('layouts.filter_menu_offcanves')
        </div>

    </main>
    <!-- Modal Area End -->

@endsection

@section('script')

    <script>
        $(document).ready(function () {

            $('#attendant_menu_link').addClass('active');
            $('#attendant_menu_link_icon').addClass('active');
            $('#attendantmaster').addClass('navbtnactive');

            let company = $('#company');
            let department = $('#department');
            let employee = $('#employee');
            let location = $('#location');
            let type = $('#type');

          

            company.select2({
                placeholder: 'Select...',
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

            department.select2({
                placeholder: 'Select...',
                width: '100%',
                allowClear: true,
                ajax: {
                    url: '{{url("department_list_sel2")}}',
                    dataType: 'json',
                    data: function(params) {
                        return {
                            term: params.term || '',
                            page: params.page || 1,
                            company: company.val()
                        }
                    },
                    cache: true
                }
            });

            employee.select2({
                placeholder: 'Select...',
                width: '100%',
                allowClear: true,
                ajax: {
                    url: '{{url("employee_list_sel2")}}',
                    dataType: 'json',
                    data: function(params) {
                        return {
                            term: params.term || '',
                            page: params.page || 1,
                            company: company.val(),
                            department: department.val(),
                            location: location.val()
                        }
                    },
                    cache: true
                }
            });

            location.select2({
                placeholder: 'Select...',
                width: '100%',
                allowClear: true,
                ajax: {
                    url: '{{url("location_list_sel2")}}',
                    dataType: 'json',
                    data: function(params) {
                        return {
                            term: params.term || '',
                            page: params.page || 1,
                            company: company.val()
                        }
                    },
                    cache: true
                }
            });

            type.on('change',function(e) {
                let type_val = $(this).val();
                if(type_val == 'Daily'){
                    $('.div_month').css('display','none');
                    $('.div_date_range').css('display','block');
                    $('#month').val('');
                }else{
                    $('.div_month').css('display','block');
                    $('.div_date_range').css('display','none');
                    $('#from_date').val('');
                    $('#to_date').val('');
                }
            });
            $('.div_month').css('display','none');

           let temp_department = '';
            let temp_employee = '';
            let temp_location = '';
            let temp_from_date = '';
            let temp_to_date = '';
            let temp_type = 'Daily';
            let temp_month = '';
            load_dt(temp_department,temp_employee,temp_location,temp_from_date,temp_to_date,temp_type,temp_month);
            
            function load_dt(department, employee, location, from_date, to_date, type = 'Daily', month){

                if(type == 'Daily'){

                    $('.month_table').css('display','none');
                    $('.daily_table').css('display','block');

                    $('#dt_head').html(
                        '<th class="no-export"></th>' +
                        '<th>ETF NO</th> ' +
                        '<th>EMP NAME</th>' +
                        '<th>DATE</th> ' +
                        '<th>FROM</th> ' +
                        '<th>TO</th>' +
                        '<th>OT HOURS</th>' +
                        '<th>D/OT HOURS</th> ' +
                        '<th>T/OT HOURS</th> ' +
                        '<th>OT TIME</th>' +
                        '<th>D/OT TIME</th> ' +
                        '<th>T/OT TIME</th> ' +
                        '<th>IS HOLIDAY</th> ' +
                        '<th>LOCATION</th> ' +
                        '<th>DEPARTMENT</th> ' +
                        '<th>ACTION</th> ' +
                        '<th class="d-none">EMPNAME</th>' +
                       '<th class="d-none">CALLING</th>' +
                       '<th class="d-none">EMPID</th>');

                    $('#ot_report_dt').DataTable({
                        "columnDefs": [
                            {
                                "targets": [0, -4],
                                "orderable": false
                            }
                        ],
                        // "lengthMenu": [[10, 25, 50, 100, 500, 1000], [10, 25, 50, 100, 500, 1000]],
                        dom: "<'row'<'col-sm-4 mb-sm-0 mb-2'B><'col-sm-2'l><'col-sm-6'f>>" + "<'row'<'col-sm-12'tr>>" +
                            "<'row'<'col-sm-5'i><'col-sm-7'p>>",
                        "buttons": [{
                                extend: 'csv',
                                className: 'btn btn-success btn-sm',
                                title: 'Approved OT  Information',
                                text: '<i class="fas fa-file-csv mr-2"></i> CSV',
                                exportOptions: { columns: ':not(.no-export)' },
                            },
                            { 
                                extend: 'pdf', 
                                className: 'btn btn-danger btn-sm', 
                                title: 'Approved OT Information', 
                                text: '<i class="fas fa-file-pdf mr-2"></i> PDF',
                                orientation: 'landscape', 
                                pageSize: 'legal', 
                                exportOptions: { columns: ':not(.no-export)' },
                                customize: function(doc) {
                                    doc.content[1].table.widths = Array(doc.content[1].table.body[0].length + 1).join('*').split('');
                                }
                            },
                            {
                                extend: 'print',
                                title: 'Approved OT  Information',
                                className: 'btn btn-primary btn-sm',
                                text: '<i class="fas fa-print mr-2"></i> Print',
                                exportOptions: { columns: ':not(.no-export)' },
                                customize: function(win) {
                                    $(win.document.body).find('table')
                                        .addClass('compact')
                                        .css('font-size', 'inherit');
                                },
                            },
                        ],
                        processing: true,
                        serverSide: true,
                        ajax: {
                            url: scripturl + '/ot_approved_list.php',
                            type: "POST",
                            data: {
                                department:department,
                                employee:employee,
                                location: location,
                                from_date: from_date,
                                to_date: to_date,
                                type: type,
                                month: month
                            }
                        },

                        columns: [
                            {
                                data: 'id',
                                orderable: false,
                                searchable: false,
                                className: 'text-center no-export',
                                render: function (data) {
                                    return '<input type="checkbox" class="selectOt" value="' + data + '">';
                                }
                            },
                            { data: 'emp_id' },
                            { data: 'employee_display' },
                            { data: 'date' },
                            { data: 'from' ,
                                render: function(data, type, row) {
                                    var date = new Date(data);
                                    var year = date.getFullYear();
                                    var month = ('0' + (date.getMonth() + 1)).slice(-2);
                                    var day = ('0' + date.getDate()).slice(-2);
                                    var hours = ('0' + date.getHours()).slice(-2);
                                    var minutes = ('0' + date.getMinutes()).slice(-2);
                                    return year + '-' + month + '-' + day + ' ' + hours + ':' + minutes;
                                }
                            },
                            { data: 'to' ,
                                render: function(data, type, row) {
                                    var date = new Date(data);
                                    var year = date.getFullYear();
                                    var month = ('0' + (date.getMonth() + 1)).slice(-2);
                                    var day = ('0' + date.getDate()).slice(-2);
                                    var hours = ('0' + date.getHours()).slice(-2);
                                    var minutes = ('0' + date.getMinutes()).slice(-2);
                                    return year + '-' + month + '-' + day + ' ' + hours + ':' + minutes;
                                }
                            },
                            {
                                data: 'hours',
                                render: function(data, type, row) {
                                    return parseFloat(data).toFixed(1);
                                }
                            },
                            { data: 'double_hours' ,
                                render: function(data, type, row) {
                                        return parseFloat(data).toFixed(1);
                                }

                            },
                            { data: 'triple_hours' ,
                                render: function(data, type, row) {
                                        return parseFloat(data).toFixed(1);
                                }
                            },
                            {
                                data: 'hours',
                                render: function(data, type, row) {
                                    return parseFloat(data) > 0 ? timeDiff(row.from, row.to) : '';
                                }
                            },
                            {
                                data: 'double_hours',
                                render: function(data, type, row) {
                                    return parseFloat(data) > 0 ? timeDiff(row.from, row.to) : '';
                                }
                            },
                            {
                                data: 'triple_hours',
                                render: function(data, type, row) {
                                    return parseFloat(data) > 0 ? timeDiff(row.from, row.to) : '';
                                }
                            },
                            { data: 'is_holiday' ,
                                render: function(data, type, row) {
                                    if(data==1){
                                        return "Yes";
                                    }
                                    else{
                                        return "No";
                                    }
                                }
                            },
                            { data: 'b_location' },
                            { data: 'dept_name' },
                            // {data: 'action'}
                            {
                                "targets": -1,
                                "className": 'text-right no-export',
                                "data": null,
                                "render": function (data, type, full) {

                                    var button = '';

                                        button += '<a href="javascript:void(0)" data-toggle="tooltip" data-id="' + full['id'] + '" data-original-title="Delete" class="delete_btn btn btn-danger btn-sm" data-toggle="tooltip" title="Remove"><i class="far fa-trash-alt"></i> </a>';

                                    return button;
                                }
                            },
                            {data: "emp_name_with_initial", 
                             visible: false
                            },
                            {data: "calling_name",
                            visible: false
                            },
                            {data: "emp_id", 
                             visible: false
                            }
                        ],
                        "bDestroy": true,
                        "order": [[ 3, "desc" ]],
                         drawCallback: function(settings) {
                                $('#selectAllOt').prop('checked', false);
                                $('[data-toggle="tooltip"]').tooltip();
                            }
                    });
                }
                else if(type == 'Monthly'){

                    $('.month_table').css('display','block');
                    $('.daily_table').css('display','none');

                    $('#dt_head_month').html('<th>Emp ID</th> ' +
                        '<th>Emp Name</th>' +
                        '<th>Month</th> ' +
                        '<th>Work Days</th> ' +
                        '<th>Leave Days</th>' +
                        '<th>No Pay Days</th>' +
                        '<th>OT HOURS</th> ' +
                        '<th>D/OT HOURS</th> ' +
                        '<th>Location</th> ' +
                        '<th>Department</th> ' );

                    $('#ot_report_monthly_dt').DataTable({
                        "columnDefs": [
                            {
                                "targets": -3,
                                "orderable": false
                            }
                        ],
                        "lengthMenu": [[10, 25, 50, 100, 500, 1000], [10, 25, 50, 100, 500, 1000]],
                        dom: 'Blfrtip',
                        buttons: [
                            {
                                extend: 'excelHtml5',
                                text: 'Excel',
                                className: 'btn btn-default btn-sm',
                                exportOptions: {
                                    columns: 'th:not(:last-child)'
                                }
                            },
                            {
                                extend: 'pdfHtml5',
                                text: 'Print',
                                className: 'btn btn-default btn-sm',
                                exportOptions: {
                                    columns: 'th:not(:last-child)'
                                }
                            }
                        ],
                        processing: true,
                        serverSide: true,
                        ajax: {
                            "url": "{{url('/ot_report_list_month')}}",
                            "data": {
                                'department':department,
                                'employee':employee,
                                'location': location,
                                'from_date': from_date,
                                'to_date': to_date,
                                'type': type,
                                'month': month
                            }
                        },

                        columns: [
                            { data: 'emp_id' },
                            { data: 'emp_name_with_initial' },
                            { data: 'month' },
                            { data: 'work_days' },
                            { data: 'leave_days' },
                            { data: 'no_pay_days' },
                            { data: 'normal_rate_otwork_hrs' },
                            { data: 'double_rate_otwork_hrs' },
                            { data: 'b_location' },
                            { data: 'dept_name' },
                            {data: "emp_name_with_initial", 
                             visible: false
                            },
                            {data: "calling_name",
                            visible: false
                            },
                            {data: "emp_id", 
                             visible: false
                            }
                        ],
                        "bDestroy": true,
                        "order": [[ 2, "desc" ]],
                         drawCallback: function(settings) {
                                $('[data-toggle="tooltip"]').tooltip();
                            }
                    });
                }


            }

            $('#from_date').on('change', function() {
                let fromDate = $(this).val();
                $('#to_date').attr('min', fromDate); 
            });

            $('#to_date').on('change', function() {
                let toDate = $(this).val();
                $('#from_date').attr('max', toDate); 
            });

            $('#formFilter').on('submit',function(e) {
                let department = $('#department').val();
                let employee = $('#employee').val();
                let location = $('#location').val();
                let from_date = $('#from_date').val();
                let to_date = $('#to_date').val();
                let type = $('#type').val();
                let month = $('#month').val();

                if (type == 'Monthly'){
                    if (month == ''){
                        alert('Please select month');
                        return false;
                    }
                }

                e.preventDefault();

                load_dt(department, employee, location, from_date, to_date, type, month);
                 closeOffcanvasSmoothly();

            });

            $(document).on('click','.delete_btn',async function(e){

                e.preventDefault();
                let id = $(this).data('id');
                let btn = $(this);
                var r = await Otherconfirmation("You want to remove this ? ");

                if(r == true){

                    $.ajaxSetup({
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        }
                    });
                    $.ajax({
                        url: "{{url('/ot_approved_delete')}}",
                        type: "POST",
                        data: {
                            'id': id
                        },
                        success: function (data) {
                              const actionObj = {
                                    icon: 'fas fa-trash-alt',
                                    title: '',
                                    message: 'Record Remove Successfully',
                                    url: '',
                                    target: '_blank',
                                    type: 'danger'
                                };
                                const actionJSON = JSON.stringify(actionObj, null, 2);
                                actionreload(actionJSON);

                        }

                    });

                }
            });

            $('#selectAllOt').on('change', function () {
                $('#ot_report_dt tbody .selectOt').prop('checked', this.checked);
            });

            $(document).on('change', '#ot_report_dt .selectOt', function () {
                let total = $('#ot_report_dt tbody .selectOt').length;
                let checked = $('#ot_report_dt tbody .selectOt:checked').length;
                $('#selectAllOt').prop('checked', total > 0 && total === checked);
            });

            $('#delete_selected').on('click', async function () {
                let btn = $(this);
                let ids = $('#ot_report_dt tbody .selectOt:checked').map(function () {
                    return $(this).val();
                }).get();

                if (ids.length === 0) {
                    Swal.fire({
                        position: 'top-end',
                        icon: 'warning',
                        title: 'Select Rows to Delete!',
                        showConfirmButton: false,
                        timer: 2500
                    });
                    return;
                }

                let r = await Otherconfirmation('You want to remove ' + ids.length + ' record(s)?');
                if (r !== true) return;

                btn.prop('disabled', true);

                $.ajax({
                    url: "{{ url('/ot_approved_delete_multiple') }}",
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        ids: ids,
                        _token: "{{ csrf_token() }}"
                    },
                    success: function (data) {
                        actionreload(JSON.stringify({
                            icon: 'fas fa-trash-alt',
                            title: '',
                            message: data.msg,
                            url: '',
                            target: '_blank',
                            type: 'danger'
                        }));
                    },
                    error: function (xhr) {
                        btn.prop('disabled', false);
                        action(JSON.stringify({
                            icon: 'fas fa-warning',
                            title: '',
                            message: xhr.status === 401 ? 'UnAuthorized' : 'Record Error',
                            url: '',
                            target: '_blank',
                            type: 'danger'
                        }));
                    }
                });
            });

        });

        function timeDiff(from, to) {
            if (!from || !to) return '';
            var f = new Date(String(from).replace(' ', 'T'));
            var t = new Date(String(to).replace(' ', 'T'));
            if (isNaN(f) || isNaN(t)) return '';

            var mins = Math.round((t - f) / 60000);
            if (mins < 0) mins += 24 * 60;

            var hh = String(Math.floor(mins / 60)).padStart(2, '0');
            var mm = String(mins % 60).padStart(2, '0');
            return hh + ':' + mm;
        }
    </script>

@endsection

