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
                         <div class="page-header-icon"><i class="fa-light fa-calendar-check"></i></div>
                         <span>Attendance Approve</span>
                     </h1>
                 </div>
             </div>
         </div>

    <div class="container-fluid mt-2 p-0 p-2">
        <div class="card">
            <div class="card-body p-0 p-2 main_card">
                <div class="row">
                    <div class="col-md-12">

                         <div class="row align-items-center mb-4">
                                <div class="col-md-12">
                                    <button class="btn btn-warning btn-sm filter-btn float-right px-3" type="button"
                                        data-toggle="offcanvas" data-target="#offcanvasRight"
                                        aria-controls="offcanvasRight"><i class="fas fa-filter mr-1"></i> Filter
                                        Records</button>
                                </div>
                                 <div class="col-12">
                                    <hr class="border-dark">
                                </div>
                                <div class="col-12 text-right">
                                    <button id="approve_att" class="btn btn-primary btn-sm px-3"><i class="fa-light fa-light fa-clipboard-check"></i>&nbsp;Approve All</button>
                                </div>
                            </div>
                        <div class="center-block fix-width scroll-inner">
                            <table class="table table-striped table-bordered table-sm small nowrap w-100" id="attendtable">
                                <thead>
                                <tr>
                                    <th>EMPLOYEE ID</th>
                                    <th>EMPLOYEE NAME</th>
                                    <th>WORK MONTH</th>
                                    <th>DEPARTMENT</th>
                                    <th>LOCATION</th>
                                    <th>WORKING WEEK DAYS</th>
                                    <th>WORKING HOURS</th>
                                    <th>LEAVE DAYS</th>
                                    <th>NO PAY DAYS</th>
                                    <th>NIGHT WORK DAYS</th>
                                </tr>
                                </thead>
                                <tbody class="response"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasRight"
                aria-labelledby="offcanvasRightLabel">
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
                                    <select name="company" id="company" class="form-control form-control-sm" required>
                                    </select>
                                </div>
                            </li>
                            <li class="mb-2">
                                <div class="col-md-12">
                                     <label class="small font-weight-bolder text-dark">Department</label>
                                    <select name="department" id="department" class="form-control form-control-sm" required>
                                    </select>
                                </div>
                            </li>
                            <li class="mb-2">
                                <div class="col-md-12">
                                    <label class="small font-weight-bolder text-dark">From</label>
                                    <input type="date" id="fromdate" name="fromdate" class="form-control form-control-sm" required>
                                </div>
                            </li>
                            <li class="mb-2">
                                <div class="col-md-12">
                                    <label class="small font-weight-bolder text-dark">To</label>
                                    <input type="date" id="todate" name="todate" class="form-control form-control-sm" required disabled>
                                </div>
                            </li>
                            <li>
                                <div class="col-md-12 d-flex justify-content-between">
                                    <button type="button" class="btn btn-danger btn-sm filter-btn px-3" id="btn-reset">
                                        <i class="fas fa-redo mr-1"></i> Reset
                                    </button>
                                    <button type="submit" class="btn btn-primary btn-sm filter-btn px-3"
                                        id="btn-filter">
                                        <i class="fas fa-search mr-2"></i>Search
                                    </button>
                                </div>
                            </li>
                        </form>
                    </ul>
                </div>
            </div>

    </div>

    <!-- Modal Area Start -->
    <div class="modal fade" id="AttendviewModal" data-backdrop="static" data-keyboard="false" tabindex="-1"
    aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header p-2">
                    <h5 class="modal-title" id="staticBackdropLabel">View Attendence</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col">
                            <div id="message"></div>
                            <table id='attendTable' class="table table-striped table-bordered table-sm small">
                                <thead>

                                </thead>
                                <tbody>

                                </tbody>
                            </table>
                            <div id="htmlbutton"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Modal Area End -->
</main>

@endsection


@section('script')

<script>
$(document).ready(function () {

    $('#attendant_menu_link').addClass('active');
    $('#attendant_menu_link_icon').addClass('active');
    $('#attendantmaster').addClass('navbtnactive');

    let company = $('#company');
    let department = $('#department');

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

    showInitialMessage();

    function load_dt(company, department, fromdate, todate) {
        $('#attendtable').DataTable({
            "destroy": true,
            "processing": true,
            "serverSide": true,
            dom: "<'row'<'col-sm-4 mb-sm-0 mb-2'B><'col-sm-2'l><'col-sm-6'f>>" + "<'row'<'col-sm-12'tr>>" +
                "<'row'<'col-sm-5'i><'col-sm-7'p>>",
            "buttons": [{
                    extend: 'csv',
                    className: 'btn btn-success btn-sm',
                    title: 'Attendance Approve Information',
                    text: '<i class="fas fa-file-csv mr-2"></i> CSV',
                },
                {
                    extend: 'pdf',
                    className: 'btn btn-danger btn-sm',
                    title: 'Attendance Approve Information',
                    text: '<i class="fas fa-file-pdf mr-2"></i> PDF',
                    orientation: 'landscape',
                    pageSize: 'legal',
                    customize: function(doc) {
                        doc.content[1].table.widths = Array(doc.content[1].table.body[0].length + 1).join('*').split('');
                    }
                },
                {
                    extend: 'print',
                    title: 'Attendance Approve  Information',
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
                "url": "{{url('/attendance_list_for_approve_pmm')}}",
                "data": {
                    'company': company,
                    'department': department,
                    'fromdate': fromdate,
                    'todate': todate
                },
            },
            columns: [
                { data: 'uid', name: 'at1.uid' },
                { data: 'emp_name_with_initial', name: 'employees.emp_name_with_initial' },
                { data: 'date', name: 'at1.date' },
                { data: 'dept_name', name: 'departments.name' },
                { data: 'location', name: 'branches.location' },
                { data: 'work_days', name: 'work_days' },
                { data: 'working_hours', name: 'working_hours' },
                { data: 'leave_days', name: 'leave_days' },
                { data: 'no_pay_days', name: 'no_pay_days' },
                { data: 'night_work_days', name: 'night_work_days' },
            ],
            "bDestroy": true,
            "order": [[ 0, "desc" ]],
        });
    }

    function validateDateRange(fromdate, todate) {
        if (!fromdate || !todate) {
            return 'Please select both From and To dates.';
        }
        if (todate < fromdate) {
            return 'To date must be greater than or equal to From date.';
        }
        const [fromYear, fromMonth] = fromdate.split('-').map(Number);
        const [toYear, toMonth] = todate.split('-').map(Number);
        const monthDiff = ((toYear - fromYear) * 12) + (toMonth - fromMonth);
        if (monthDiff > 1) {
            return 'To date must be within a maximum of 2 months from the selected From date.';
        }
        return null;
    }

    function showValidationWarning(message) {
        const actionObj = {
            icon: 'fas fa-warning',
            title: '',
            message: message,
            url: '',
            target: '_blank',
            type: 'danger'
        };
        action(JSON.stringify(actionObj, null, 2));
    }

    $('#formFilter').on('submit', function(e) {
        e.preventDefault();
        let department = $('#department').val();
        let company = $('#company').val();
        let fromdate = $('#fromdate').val();
        let todate = $('#todate').val();

        const errorMsg = validateDateRange(fromdate, todate);
        if (errorMsg) {
            showValidationWarning(errorMsg);
            return;
        }

        load_dt(company, department, fromdate, todate);
        closeOffcanvasSmoothly();
    });

    $(document).on('click', '#approve_att', async function (e) {
        e.preventDefault();
        let department = $('#department').val();
        let company = $('#company').val();
        let fromdate = $('#fromdate').val();
        let todate = $('#todate').val();

        const errorMsg = validateDateRange(fromdate, todate);
        if (errorMsg) {
            showValidationWarning(errorMsg);
            return;
        }

        var r = await Otherconfirmation("You want to Edit this ? ");

        if (r == true) {
            $('#approve_att').html('<i class="fa fa-spinner fa-spin mr-2"></i> Processing').prop('disabled', true);
            $.ajax({
                url: "{{url('/AttendentAprovelBatch_pmm')}}",
                method: "POST",
                data: {
                    department: department,
                    company: company,
                    fromdate: fromdate,
                    todate: todate,
                    _token: $('input[name=_token]').val(),
                },
                success: function (data) {
                    if (data.errors) {
                        const actionObj = {
                            icon: 'fas fa-warning',
                            title: '',
                            message: 'Record Error',
                            url: '',
                            target: '_blank',
                            type: 'danger'
                        };
                        const actionJSON = JSON.stringify(actionObj, null, 2);
                        action(actionJSON);
                    }
                    if (data.success) {
                        const actionObj = {
                            icon: 'fas fa-save',
                            title: '',
                            message: 'Attendance Successfully  Approved',
                            url: '',
                            target: '_blank',
                            type: 'success'
                        };
                        const actionJSON = JSON.stringify(actionObj, null, 2);
                        actionreload(actionJSON);
                    }
                },
                error: function (xhr) {
                    var msg = 'Attendance Approval Failed. Please Recheck Attendance Data.';

                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        msg = xhr.responseJSON.message;
                    } else if (xhr.status === 401) {
                        msg = 'You are not authorized to approve attendance.';
                    }

                    const actionObj = {
                        icon: 'fas fa-warning',
                        title: '',
                        message: msg,
                        url: '',
                        target: '_blank',
                        type: 'danger'
                    };
                    const actionJSON = JSON.stringify(actionObj, null, 2);
                    action(actionJSON);
                },
                complete: function () {
                    $('#approve_att').html('<i class="fa-light fa-light fa-clipboard-check"></i>&nbsp;Approve All').prop('disabled', false);
                }
            });
        }
    });

    // Offcanvas toggle functionality
    $('[data-toggle="offcanvas"]').on('click', function () {
        var target = $(this).data('target');
        $(target).addClass('show');
        $('body').addClass('offcanvas-open');

        $('<div class="offcanvas-backdrop fade show"></div>').appendTo('body');
    });

    $(document).on('click', '.offcanvas-backdrop', function () {
        closeOffcanvasSmoothly();
    });

    $('[data-dismiss="offcanvas"]').on('click', function () {
        closeOffcanvasSmoothly();
    });

    $('#btn-reset').on('click', function () {
        $('#formFilter')[0].reset();
        $('#company').val(null).trigger('change');
        $('#department').val(null).trigger('change');
        updateToDateConstraints();
    });

    $('#fromdate').on('change', function() {
        updateToDateConstraints();
    });
});

function showInitialMessage() {
    $('.response').html(
        '<tr>' +
        '<td colspan="10" class="text-center py-5">' +
        '<div class="d-flex flex-column align-items-center">' +
        '<i class="fas fa-filter fa-3x text-muted mb-2"></i>' +
        '<h4 class="text-muted mb-2">No Records Found</h4>' +
        '<p class="text-muted">Use the filter options to get records</p>' +
        '</div>' +
        '</td>' +
        '</tr>'
    );
}

function closeOffcanvasSmoothly(offcanvasId = '#offcanvasRight') {
    const offcanvas = $(offcanvasId);
    const backdrop = $('.offcanvas-backdrop');

    offcanvas.addClass('hiding');
    backdrop.addClass('fading');

    setTimeout(() => {
        offcanvas.removeClass('show hiding');
        backdrop.remove();
        $('body').removeClass('offcanvas-open');
    }, 900);
}

function updateToDateConstraints() {
    const fromDateVal = $('#fromdate').val();
    const toDateInput = $('#todate');

    if (fromDateVal) {
        const [year, month] = fromDateVal.split('-').map(Number);
        const minDate = fromDateVal;

        // Maximum is the end of the next month (max 2 calendar months total)
        const maxDateObj = new Date(year, month + 1, 0);
        const maxYear = maxDateObj.getFullYear();
        const maxMonth = String(maxDateObj.getMonth() + 1).padStart(2, '0');
        const maxDay = String(maxDateObj.getDate()).padStart(2, '0');
        const maxDate = `${maxYear}-${maxMonth}-${maxDay}`;

        toDateInput.attr('min', minDate);
        toDateInput.attr('max', maxDate);
        toDateInput.prop('disabled', false);

        const currentToDate = toDateInput.val();
        if (currentToDate && (currentToDate < minDate || currentToDate > maxDate)) {
            toDateInput.val('');
        }
    } else {
        toDateInput.val('');
        toDateInput.prop('disabled', true);
        toDateInput.removeAttr('min');
        toDateInput.removeAttr('max');
    }
}
</script>

@endsection
