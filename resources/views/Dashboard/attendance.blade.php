@extends('layouts.app')

@section('content')

<main>
     <div class="page-header">
        <div class="container-fluid d-none d-sm-block shadow">
             @include('layouts.attendant&leave_nav_bar')
        </div>
        <div class="container-fluid">
            <div class="page-header-content py-3 px-2">
                <h1 class="page-header-title ">
                    <div class="page-header-icon"><i class="fa-light fa-calendar-pen"></i></div>
                    <span>Attendance & Leave</span>
                </h1>
            </div>
        </div>
    </div>
    <div class="container-fluid mt-2 p-0 p-2">
        <div class="card">
            <div class="card-body p-0 p-2">
                <div class="row">
                    <div class="col-12">
                      
                    </div>
                    <div class="col-12 mb-4">
                        <div class="card border shadow-sm">
                            <div class="card-header dash-title">Top 5 Leaves For This Month</div>
                            <div class="card-body p-3">
                        <div class="center-block fix-width scroll-inner">
                            <table class="table table-striped table-hover nowrap dash-table top5-table" style="width: 100%" id="top_leaves_table">
                                <thead>
                                    <tr>
                                        <th>EMP ID</th>
                                        <th>EMPLOYEE</th>
                                        <th>DEPARTMENT</th>
                                        <th>LEAVES COUNT</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($getmostleaves as $dettail)
                                        <tr>
                                            <td>{{ $dettail->emp_id }}</td>
                                            <td>{{ $dettail->emp_name_with_initial }}</td>
                                            <td>{{ $dettail->dept_name }}</td>
                                            <td>{{ $dettail->total }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                     <div class="row">
                        <div class="col-sm-12 col-md-3 pb-3">
                        <div class="card border h-100 p-2 d-flex align-items-center justify-content-center">
                            <div class="calendar border leave-calendar" style="width:100% !important; max-width:100% !important; height:auto !important; margin:0 !important;">
                                <div class="calendar-header text-left">
                                    <div class="year" id="calendarYear"></div>
                                    <div class="date" id="calendarDate"></div>
                                </div>
                                <div class="calendar-nav">
                                    <button onclick="prevMonth()">&#10094;</button>
                                    <div id="monthYear"></div>
                                    <button onclick="nextMonth()">&#10095;</button>
                                </div>
                                <div class="calendar-body">
                                    <table style="width:100% !important; table-layout:fixed; text-align:center; border-collapse:separate; border-spacing:4px;">
                                        <thead>
                                            <tr>
                                                <th style="font-size:1.35rem !important; padding:14px 0 !important;">S</th>
                                                <th style="font-size:1.35rem !important; padding:14px 0 !important;">M</th>
                                                <th style="font-size:1.35rem !important; padding:14px 0 !important;">T</th>
                                                <th style="font-size:1.35rem !important; padding:14px 0 !important;">W</th>
                                                <th style="font-size:1.35rem !important; padding:14px 0 !important;">T</th>
                                                <th style="font-size:1.35rem !important; padding:14px 0 !important;">F</th>
                                                <th style="font-size:1.35rem !important; padding:14px 0 !important;">S</th>
                                            </tr>
                                        </thead>
                                        <tbody id="calendarDays"></tbody>
                                    </table>
                                </div>
                                <div id="calendarStatus" class="text-danger text-center small"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-12 col-md-9 pb-3">
                        <div class="card border h-100 p-3">
                            <div class="card-body p-3">
                                <h5 class="title-style"><span>{{strtoupper(date('F / Y'))}} LEAVE INFORMATION</span></h5>
                                <div class="center-block fix-width scroll-inner" style="max-height: 600px;overflow-y: auto;padding-right: 5px;">
                                    <table class="table table-hover dash-table w-100">
                                        <thead>
                                            <tr>
                                                <th colspan="2">EMPLOYEE</th>
                                                <th>LEAVE TYPE</th>
                                                <th>DATE</th>
                                                <th>DAYS</th>
                                                <th>REASON</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($leavedatalist as $leavelist)
                                                @php
                                                    $employeePicture = $leavelist->emp_pic_filename;
                                                    $imagePath = '';
                                                    if (file_exists(public_path("images/{$employeePicture}")) && !empty($employeePicture)) {
                                                        $imagePath = asset("public/images/{$employeePicture}");
                                                    } else {
                                                        $employeeGender = \App\Employee::where('emp_id', $leavelist->emp_id)->pluck('emp_gender')->first();
                                                        if(empty($employeeGender)){
                                                            $employeeGender = "Male";
                                                        }
                                                        $imagePath = $employeeGender == "Male" 
                                                            ? asset("public/images/man.png") 
                                                            : asset("public/images/girl.png");
                                                    }
                                                @endphp
                                            <tr>
                                                <td style='width: 2.5rem;' nowrap>
                                                    <img style="height: 2.5rem;width: 2.5rem;margin-right: 1rem;border-radius: 100%;" src="{{$imagePath}}" alt="Employee Photo"/>
                                                </td>
                                                <td nowrap>
                                                    {{$leavelist->emp_name_with_initial}}<br>
                                                    <small class="text-muted">{{$leavelist->department}}</small>
                                                </td>
                                                <td nowrap class="align-middle">{{$leavelist->leave_type}}</td>
                                                <td nowrap class="align-middle">{{$leavelist->leave_from}}</td>
                                                <td nowrap class="align-middle">{{$leavelist->no_of_days}}</td>
                                                <td class="align-middle">{{$leavelist->reson}}</td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                     </div>
                    </div>

                    <div class="col-12 mb-4">
                        <div class="card border shadow-sm">
                            <div class="card-header dash-title">Top 5 Attendance For This Month</div>
                            <div class="card-body p-3">
                        <div class="center-block fix-width scroll-inner">
                           <table class="table table-striped table-hover nowrap dash-table top5-table" style="width: 100%" id="top_attendance_table">
                                <thead>
                                    <tr>
                                        <th>DEPARTMENT</th>
                                        <th>ATTENDANCE</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($departmentWithMostAttendance as $dettail)
                                    <tr>
                                        <td>{{ $dettail['dept_name'] }}</td>
                                        @php
                                            $totalAttendanceCount = is_array($dettail['attendance_count']) ? array_sum($dettail['attendance_count']) : $dettail['attendance_count'];
                                        @endphp
                                        <td>{{ $totalAttendanceCount }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>                                
                            </table>
                        </div>
                            </div>
                        </div>
                    </div>
                    

                    <div class="col-12 mb-4">
                        <div class="card border shadow-sm">
                            <div class="card-header dash-title">Top 5 OT For This Month</div>
                            <div class="card-body p-3">
                        <div class="center-block fix-width scroll-inner">
                           <table class="table table-striped table-hover nowrap dash-table top5-table" style="width: 100%" id="top_ot_table">
                                <thead>
                                    <tr>
                                        <th>EMP NO</th>
                                        <th>EMPLOYEE</th>
                                        <th>SINGLE OT</th>
                                        <th>DOUBLE OT</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($getmostot as $dettail)
                                        <tr>
                                            <td>{{ $dettail->emp_etfno }}</td>
                                            <td>{{ $dettail->emp_name_with_initial }}</td>
                                            <td>{{ $dettail->normaltotal }}</td>
                                            <td>{{ $dettail->doubletotal }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                            </div>
                        </div>
                    </div>


                </div>    
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="leaveModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="margin-left:auto; margin-right:auto;" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="leaveModalTitle"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover dash-table w-100" id="leave_modal_table">
                        <thead>
                            <tr>
                                <th>EMPLOYEE</th>
                                <th>DEPARTMENT</th>
                                <th>LEAVE TYPE</th>
                                <th>FROM</th>
                                <th>TO</th>
                                <th>DAYS</th>
                                <th>REASON</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    /* ---------- Calendar ---------- */
    .leave-calendar { width: 100% !important; max-width: 560px !important; height: auto !important; margin: 0 auto; }
    .leave-calendar .calendar-body table { width: 100%; table-layout: fixed; text-align: center; border-collapse: separate; border-spacing: 4px; }
    .leave-calendar .calendar-body th { font-size: 1.25rem; padding: 12px 0; }
    .leave-calendar .calendar-body td { height: 66px; font-size: 1.25rem; cursor: pointer; }
    .leave-calendar .calendar-body td.has-leave {
        background-color: #ff1744 !important;
        color: #fff !important;
        font-weight: 700;
        border-radius: 50%;
    }
    .leave-calendar .calendar-body td.selected.has-leave { box-shadow: inset 0 0 0 3px #5b3f99; }

    /* ---------- Tables ---------- */
    .dash-table { font-size: .875rem; border-bottom: 1px solid #e3e6ec; }
    .dash-table thead th {
        background: #eef1f9;
        color: #33415c;
        font-weight: 700;
        padding: 14px 16px !important;
        border-top: 0;
        border-bottom: 2px solid #3550a8 !important;
        white-space: nowrap;
    }
    .dash-table tbody td { padding: 14px 16px !important; vertical-align: middle; line-height: 1.6; }
    .dash-table.table-hover tbody tr:hover { background-color: #e6edff; }
    .dataTables_wrapper .row { margin-bottom: 8px; }
    .dash-title { font-size: 1.15rem; font-weight: 700; color: #33415c; background: #fff; }
    table.table.dash-table {
        border-collapse: separate !important;
        border-spacing: 0 8px !important;
        border: 0;
    }
    table.table.dash-table tbody td {
        background: #f7f8fc;
        border-width: 1px 0 !important;
        border-style: solid !important;
        border-color: #dde1ec !important;
    }
    table.table.dash-table tbody td:first-child { border-left-width: 4px !important; border-left-color: #3550a8 !important; border-radius: 6px 0 0 6px; }
    table.table.dash-table tbody td:last-child { border-right-width: 1px !important; border-radius: 0 6px 6px 0; }
    table.table.dash-table tbody tr:hover td { background: #e6edff; }
</style>
              
@endsection


@section('script')

<script>
$(document).ready(function(){
    $('#attendant_menu_link').addClass('active');
    $('#attendant_menu_link_icon').addClass('active');

    // ---------- Calendar ----------
    const months = ['January', 'February', 'March', 'April', 'May', 'June',
                    'July', 'August', 'September', 'October', 'November', 'December'];
    const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    let selectedDate = new Date();
    let currentMonth = selectedDate.getMonth();
    let currentYear = selectedDate.getFullYear();
    let leavesByDate = {};

    // ===== Calendar eke circle size saha color methanin wenas karanna =====
    const CIRCLE_SIZE = '38px';
    const LEAVE_COLOR = '#81d4fa';   // la nil (leave thiyena dawas)
    const TODAY_COLOR = '#1ac6d9';   // select karapu dawasa

    function pad(n) {
        return String(n).padStart(2, '0');
    }

    function dateKey(year, month, day) {
        return `${year}-${pad(month + 1)}-${pad(day)}`;
    }

    function loadMonth() {
        const month = currentMonth, year = currentYear;
        leavesByDate = {};
        $('#calendarStatus').text('');
        renderCalendar();

        $.getJSON("{{ route('attendance.calendarleaves') }}", { month: `${year}-${pad(month + 1)}` })
            .done(function (data) {
                // ignore old responses when the user clicks next/prev quickly
                if (month !== currentMonth || year !== currentYear) return;
                leavesByDate = data;
                renderCalendar();
            })
            .fail(function () {
                $('#calendarStatus').text('Could not load leaves.');
            });
    }

    function renderCalendar() {
        const firstDay = new Date(currentYear, currentMonth, 1).getDay();
        const lastDate = new Date(currentYear, currentMonth + 1, 0).getDate();

        $('#calendarYear').text(selectedDate.getFullYear());
        $('#calendarDate').text(`${days[selectedDate.getDay()]}, ${selectedDate.getDate()} ${months[selectedDate.getMonth()].substr(0, 3)}`);
        $('#monthYear').text(`${months[currentMonth]} ${currentYear}`);

        const selectedKey = dateKey(selectedDate.getFullYear(), selectedDate.getMonth(), selectedDate.getDate());
        let date = 1;
        let table = '';

        // always 6 rows to keep the height the same
        for (let i = 0; i < 6; i++) {
            let row = '<tr>';
            for (let j = 0; j < 7; j++) {
                if ((i === 0 && j < firstDay) || date > lastDate) {
                    row += '<td style="height:52px;"></td>';
                    continue;
                }
                const key = dateKey(currentYear, currentMonth, date);
                let circle = `display:inline-block; width:${CIRCLE_SIZE}; height:${CIRCLE_SIZE}; line-height:${CIRCLE_SIZE}; border-radius:50%;`;
                if (leavesByDate[key]) {
                    circle += `background:${LEAVE_COLOR}; color:#0b3c5d;`;
                    if (key === selectedKey) circle += 'box-shadow:0 0 0 3px #0277bd;';
                } else if (key === selectedKey) {
                    circle += `background:${TODAY_COLOR}; color:#fff;`;
                }
                row += `<td style="height:52px !important; padding:0 !important; font-size:1.2rem !important; cursor:pointer; vertical-align:middle;" data-day="${date}"><span style="${circle}">${date}</span></td>`;
                date++;
            }
            table += row + '</tr>';
        }
        $('#calendarDays').html(table);
    }

    let leaveModalTable = null;

    function showLeaves(key) {
        $('#leaveModalTitle').text(`Leaves on ${key}`);

        if (!leaveModalTable) {
            const fields = ['emp_name_with_initial', 'department', 'leave_type',
                            'leave_from', 'leave_to', 'no_of_days', 'reson'];

            leaveModalTable = $('#leave_modal_table').DataTable({
                dom: "<'row'<'col-sm-6 mb-sm-0 mb-2'B><'col-sm-6'f>>" +
                     "<'row'<'col-sm-12'tr>>" +
                     "<'row'<'col-sm-5'i><'col-sm-7'p>>",
                pageLength: 10,
                order: [[0, 'asc']],
                autoWidth: false,
                columns: fields.map(field => ({
                    data: field,
                    defaultContent: '',
                    render: $.fn.dataTable.render.text() // escape the values
                })),
                buttons: exportButtons(() => $('#leaveModalTitle').text())
            });
        }

        leaveModalTable.search('').clear().rows.add(leavesByDate[key]).draw();
        $('#leaveModal').modal('show');
    }

    $('#leaveModal').on('shown.bs.modal', function () {
        if (leaveModalTable) leaveModalTable.columns.adjust();
    });

    $('#calendarDays').on('click', 'td[data-day]', function () {
        const day = Number($(this).data('day'));
        const key = dateKey(currentYear, currentMonth, day);
        selectedDate = new Date(currentYear, currentMonth, day);
        renderCalendar();
        if (leavesByDate[key]) showLeaves(key);
    });

    function changeMonth(step) {
        const d = new Date(currentYear, currentMonth + step, 1);
        currentMonth = d.getMonth();
        currentYear = d.getFullYear();
        loadMonth();
    }

    // the buttons use onclick="", so these must be global
    window.prevMonth = () => changeMonth(-1);
    window.nextMonth = () => changeMonth(1);

    loadMonth();

    // ---------- DataTables ----------
    function exportButtons(title) {
        return [
                {
                    extend: 'csv',
                    className: 'btn btn-success btn-sm',
                    title: title,
                    text: '<i class="fas fa-file-csv mr-2"></i> CSV'
                },
                {
                    extend: 'pdf',
                    className: 'btn btn-danger btn-sm',
                    title: title,
                    text: '<i class="fas fa-file-pdf mr-2"></i> PDF',
                    orientation: 'landscape',
                    pageSize: 'legal',
                    customize: function (doc) {
                        doc.content[1].table.widths = Array(doc.content[1].table.body[0].length + 1).join('*').split('');
                    }
                },
                {
                    extend: 'print',
                    className: 'btn btn-primary btn-sm',
                    title: title,
                    text: '<i class="fas fa-print mr-2"></i> Print',
                    customize: function (win) {
                        $(win.document.body).find('table')
                            .addClass('compact')
                            .css('font-size', 'inherit');
                    }
                }
        ];
    }

    function initTopTable(selector, title) {
        $(selector).DataTable({
            dom: "<'row'<'col-sm-6 mb-sm-0 mb-2'B><'col-sm-6'f>>" +
                 "<'row'<'col-sm-12'tr>>",
            paging: false,
            order: [], // controller eken ena Top 5 order eka
            buttons: exportButtons(title)
        });
    }

    initTopTable('#top_leaves_table', 'Top 5 Leaves');
    initTopTable('#top_attendance_table', 'Top 5 Attendance');
    initTopTable('#top_ot_table', 'Top 5 OT');


});
</script>

@endsection