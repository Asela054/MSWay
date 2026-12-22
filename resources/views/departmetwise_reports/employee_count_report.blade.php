@extends('layouts.app')

@section('content')
<main>
    <div class="page-header">
        <div class="container-fluid d-none d-sm-block shadow">
            @include('layouts.reports_nav_bar')
        </div>
        <div class="container-fluid">
            <div class="page-header-content py-3 px-2">
                <h1 class="page-header-title ">
                    <div class="page-header-icon"><i class="fa-light fa-file-contract"></i></div>
                    <span>Employee Count Report</span>
                </h1>
            </div>
        </div>
    </div>
    <div class="container-fluid mt-2 p-0 p-2">
        <div class="card">
            <div class="card-body p-0 p-2">
                <div class="row">
                    <div class="col-md-12">
                        <button class="btn btn-warning btn-sm filter-btn float-right px-3" type="button"
                            data-toggle="offcanvas" data-target="#offcanvasRight" aria-controls="offcanvasRight"><i
                                class="fas fa-filter mr-1"></i> Filter
                            Records</button><br><br>
                    </div>
                    <div class="col-12">
                        <div class="center-block fix-width scroll-inner">
                            <table class="table table-striped table-bordered table-sm small nowrap" style="width: 100%" id="empcounttable">
                                <thead>
                                    <tr>
                                        <th>COMPANY</th>
                                        <th>DEPARTMENT</th>
                                        <th>MAXIMUM EMPLOYEES</th>
                                        <th>CURRENT EMPLOYEES</th>
                                        <th>AVAILABLE EMPLOYEES</th>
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
                                <select name="company" id="company" class="form-control form-control-sm">
                                </select>
                            </div>
                        </li>
                        <li class="mb-2">
                            <div class="col-md-12">
                                <label class="small font-weight-bolder text-dark">Department</label>
                                <select name="department" id="department" class="form-control form-control-sm">
                                </select>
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
</main>

@endsection
@section('script')

<script>
$(document).ready(function() {

    $('#report_menu_link').addClass('active');
    $('#report_menu_link_icon').addClass('active');
    $('#departmentvisereport').addClass('navbtnactive');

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

    company.on('change', function() {
        department.val(null).trigger('change');
    });

    load_dt('', '');

    function load_dt(companyVal, departmentVal) {
        $('#empcounttable').DataTable({
            "destroy": true,
            "processing": true,
            "serverSide": true,
            dom: "<'row'<'col-sm-4 mb-sm-0 mb-2'B><'col-sm-2'l><'col-sm-6'f>>" + "<'row'<'col-sm-12'tr>>" +
                "<'row'<'col-sm-5'i><'col-sm-7'p>>",
            "buttons": [{
                    extend: 'csv',
                    className: 'btn btn-success btn-sm',
                    title: 'Employee Count Report',
                    text: '<i class="fas fa-file-csv mr-2"></i> CSV',
                },
                {
                    text: '<i class="fas fa-file-pdf mr-2"></i> PDF',
                    className: 'btn btn-danger btn-sm',
                    action: function(e, dt, node, config) {
                        generatePDF();
                    }
                },
                {
                    extend: 'print',
                    title: 'Employee Count Report',
                    className: 'btn btn-primary btn-sm',
                    text: '<i class="fas fa-print mr-2"></i> Print',
                    customize: function(win) {
                        $(win.document.body).find('table')
                            .addClass('compact')
                            .css('font-size', 'inherit');
                    },
                },
            ],
            ajax: {
                url: scripturl + "/rpt_employee_count_list.php",
                type: "POST",
                data: {
                    'company': companyVal,
                    'department': departmentVal
                },
            },
            columns: [
                { data: 'company_name' },
                { data: 'department_name' },
                { data: 'max_employees' },
                { data: 'current_employees' },
                { data: 'available_employees' }
            ],
            "bDestroy": true,
            "order": [[ 0, "asc" ], [ 1, "asc" ]],
        });
    }

    $('#formFilter').on('submit', function(e) {
        e.preventDefault();
        let companyVal = $('#company').val();
        let departmentVal = $('#department').val();

        load_dt(companyVal, departmentVal);
        closeOffcanvasSmoothly();
    });

    $('#btn-reset').on('click', function() {
        $('#formFilter')[0].reset();
        $('#company').val(null).trigger('change');
        $('#department').val(null).trigger('change');
        load_dt('', '');
    });

});

function generatePDF() {
    const companyText = $('#company option:selected').text() || 'All';
    const departmentText = $('#department option:selected').text() || 'All';
    const currentDate = new Date().toLocaleDateString();

    const table = $('#empcounttable').DataTable();
    const tableData = table.rows({ filter: 'applied' }).data();

    const doc = new jsPDF('p', 'mm', 'a4');

    doc.setFontSize(14);
    doc.setFont('helvetica', 'bold');
    doc.text('Employee Count Report', doc.internal.pageSize.getWidth() / 2, 15, { align: 'center' });

    doc.setFontSize(8);
    doc.setFont('helvetica', 'normal');

    let yPos = 25;
    doc.text(`Company: ${companyText}`, 15, yPos);
    doc.text(`Generated on: ${currentDate}`, doc.internal.pageSize.getWidth() - 15, yPos, { align: 'right' });

    yPos += 5;
    doc.text(`Department: ${departmentText}`, 15, yPos);

    yPos += 5;
    doc.setLineWidth(0.3);
    doc.line(15, yPos, doc.internal.pageSize.getWidth() - 15, yPos);
    yPos += 5;

    const headers = [[
        'COMPANY', 'DEPARTMENT', 'MAXIMUM EMPLOYEES', 'CURRENT EMPLOYEES', 'AVAILABLE EMPLOYEES'
    ]];

    const body = [];
    let rowCount = 0;
    let totalMax = 0;
    let totalCurrent = 0;
    let totalAvailable = 0;

    if (!tableData || tableData.length === 0) {
        doc.setFontSize(8);
        doc.setTextColor(255, 0, 0);
        doc.text('No data available for the selected filters', doc.internal.pageSize.getWidth() / 2, yPos + 20, { align: 'center' });
        doc.save('Employee_Count_Report_No_Data.pdf');
        return;
    }

    tableData.each(function(value) {
        const maxEmp = parseInt(value.max_employees, 10) || 0;
        const currEmp = parseInt(value.current_employees, 10) || 0;
        const availEmpDisplay = (value.available_employees !== null && value.available_employees !== undefined && value.available_employees !== '')
            ? value.available_employees
            : '-';
        const availEmpNum = parseInt(value.available_employees, 10);

        totalMax += maxEmp;
        totalCurrent += currEmp;
        if (!isNaN(availEmpNum)) {
            totalAvailable += availEmpNum;
        }

        body.push([
            value.company_name || '',
            value.department_name || '',
            maxEmp,
            currEmp,
            availEmpDisplay
        ]);
        rowCount++;
    });

    const margin = 10;

    doc.autoTable({
        startY: yPos,
        head: headers,
        body: body,
        theme: 'grid',
        styles: {
            fontSize: 8,
            cellPadding: 3,
            overflow: 'linebreak',
            textAlign: 'left',
            valign: 'middle'
        },
        headStyles: {
            fillColor: [41, 128, 185],
            textColor: 255,
            fontStyle: 'bold',
            halign: 'center',
            fontSize: 8,
            cellPadding: 3
        },
        columnStyles: {
            0: { cellWidth: 50, halign: 'left' },
            1: { cellWidth: 50, halign: 'left' },
            2: { cellWidth: 30, halign: 'center' },
            3: { cellWidth: 30, halign: 'center' },
            4: { cellWidth: 30, halign: 'center' }
        },
        alternateRowStyles: {
            fillColor: [245, 245, 245]
        },
        margin: { left: margin, right: margin },
        pageBreak: 'auto',
        tableWidth: 'auto',
        showHead: 'everyPage',
        willDrawPage: function(data) {
            const companyName = $('#company_name').val() || 'Company Name';
            doc.setFontSize(7);
            doc.setFont('helvetica', 'normal');
            doc.text(companyName, margin, 10);
            doc.text(`Page ${data.pageNumber}`, doc.internal.pageSize.getWidth() - margin, 10, { align: 'right' });

            if (data.pageNumber > 1) {
                doc.setFontSize(9);
                doc.setFont('helvetica', 'bold');
                doc.text('Employee Count Report (Continued)', doc.internal.pageSize.getWidth() / 2, 18, { align: 'center' });
            }
        }
    });

    const totalPages = doc.internal.getNumberOfPages();
    if (totalPages > 0) {
        doc.setPage(totalPages);
        const finalY = doc.lastAutoTable ? doc.lastAutoTable.finalY + 10 : 150;

        if (finalY < doc.internal.pageSize.getHeight() - 40 && rowCount > 0) {
            doc.setFontSize(8);
            doc.setFont('helvetica', 'bold');
            doc.text('Report Summary:', margin, finalY);

            doc.setFont('helvetica', 'normal');
            doc.setFontSize(7);
            doc.text(`Total Departments: ${rowCount}`, margin, finalY + 6);
            doc.text(`Total Maximum Employees: ${totalMax}`, margin, finalY + 12);
            doc.text(`Total Current Employees: ${totalCurrent}`, margin, finalY + 18);
            doc.text(`Total Available Employees: ${totalAvailable}`, margin, finalY + 24);
        }

        doc.setFontSize(6);
        const generatedBy = $('#emp_name').val() || 'System User';
        const companyName = $('#company_name').val() || 'Company Name';
        const footerY = doc.internal.pageSize.getHeight() - 10;

        if (footerY > 20) {
            doc.text(`Generated by: ${generatedBy}`, margin, footerY);
            doc.text(`Date: ${currentDate}`, doc.internal.pageSize.getWidth() / 2, footerY, { align: 'center' });
            doc.text(companyName, doc.internal.pageSize.getWidth() - margin, footerY, { align: 'right' });
        }
    }

    const fileName = `Employee_Count_Report_${currentDate.replace(/[^0-9]/g, '')}.pdf`;
    doc.save(fileName);
}
</script>

@endsection
