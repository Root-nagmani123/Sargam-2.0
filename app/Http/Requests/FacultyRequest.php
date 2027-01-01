<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\{City, FacultyMaster};
use Illuminate\Validation\Rule;

class FacultyRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {

        $existingFaculty = FacultyMaster::find($this->faculty_id);
        $otherCityPks = City::whereRaw('LOWER(city_name) = ?', ['other'])->pluck('pk')->toArray();
        return [
            // Basic Info
            // Only active types for new records; an existing record may keep its
            // current type even if that type has since been deactivated.
            'facultyType' => [
                'required',
                Rule::exists('faculty_type_master', 'pk')->where(function ($q) use ($existingFaculty) {
                    $q->where('active_inactive', 1);
                    if ($existingFaculty && !empty($existingFaculty->faculty_type)) {
                        $q->orWhere('pk', $existingFaculty->faculty_type);
                    }
                }),
            ],
            'country' => 'required|exists:country_master,pk',
            'current_sector' => 'required|exists:faculty_sector_master,pk',
            //'joiningdate' => 'required|date',
            'email' => 'nullable|email:rfc,dns',
            'alternativeEmail' => 'nullable|email:rfc,dns',
            'mobile' => ['nullable', 'digits:10'],
            'photo' => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
            // faculty_master.abbreviation is VARCHAR(12); a longer value fails the whole save.
            'abbreviation' => 'nullable|string|max:12',
        ];
    }

    public function messages()
    {
        return [
            // Basic Info

            'facultyType.required' => 'Faculty Type is required.',
            'facultyType.exists'   => 'Selected Faculty Type is invalid or inactive.',
            'current_sector.required' => 'Please select the current sector.',
            'current_sector.integer' => 'The sector field must be a valid selection.',
            'current_sector.exists' => 'Please select a valid sector.',
            // 'facultyType.required' => 'Faculty type is required',
            // 'firstName.required' => 'First name is required',
            // 'middlename.required' => 'Middle name is required',
            // 'lastname.required' => 'Last name is required',
            // 'fullname.required' => 'Full name is required',
            // 'firstName.regex' => 'First name must contain only letters and spaces',
            // 'middlename.regex' => 'Middle name must contain only letters and spaces',
            // 'lastname.regex' => 'Last name must contain only letters and spaces',
            // 'fullname.regex' => 'Full name must contain only letters and spaces',
            // 'gender.required' => 'Gender is required',
            // 'landline.required' => 'Landline number is required',
            // 'mobile.required' => 'Mobile number is required',
            // 'country.required' => 'Country is required',
            // 'state.required' => 'State is required',
            // 'city.required' => 'City is required',
            // 'email.required' => 'Email is required',
            'email.email' => 'Please enter a valid email address (e.g. name@example.com)',
            'alternativeEmail.email' => 'Please enter a valid alternate email address (e.g. name@example.com)',
            // 'alternativeEmail.required' => 'Alternative email is required',
            'mobile.digits' => 'Mobile number must be exactly 10 digits',
            'abbreviation.max' => 'Abbreviation may not be longer than 12 characters.',
            'photo.image' => 'The photo must be an image file.',
            'photo.mimes' => 'Only JPG and PNG formats are allowed for the photo.',
            'photo.max' => 'The photo must not exceed 2 MB.',
            // 'photo.required' => 'Photo is required',
            // 'document.required' => 'Document is required',
            // 'residence_address.required' => 'Residence address is required',
            // 'permanent_address.required' => 'Permanent address is required',

            // Qualification Details
            // 'degree.*.required' => 'Degree is required',
            // 'university_institution_name.*.required' => 'University/Institution name is required',
            // 'year_of_passing.*.required' => 'Year of passing is required',
            // 'percentage_CGPA.*.required' => 'Percentage/CGPA is required',
            // 'certificate.*.required' => 'Certificates are required',
            // 'certificate.*.mimes' => 'Certificates must be a file of type: pdf, jpg, jpeg, png.',

            // Experience Details
            // 'experience.*.required' => 'Experience is required',
            // 'specialization.*.required' => 'Specialization is required',
            // 'institution.*.required' => 'Institution is required',
            // 'position.*.required' => 'Position is required',
            // 'duration.*.required' => 'Duration is required',
            // 'work.*.required' => 'Work is required',


            // Bank Details
            // 'bankname.required' => 'Bank name is required',
            // 'accountnumber.required' => 'Account number is required',
            // 'ifsccode.required' => 'IFSC code is required',
            // 'pannumber.required' => 'PAN number is required',
            // 'pannumber.string' => 'PAN number must be a string',
            // 'pannumber.max' => 'PAN number must not exceed 10 characters',
            // 'pannumber.regex' => 'PAN number must be a valid format',
            // 'pannumber.unique' => 'PAN number must be unique',
            // 'pannumber.min' => 'PAN number must be at least 10 characters',

            // Other information
            // 'researchpublications.required' => 'Research publications are required',
            // 'professionalmemberships.required' => 'Professional memberships are required',
            // 'recommendationdetails.required' => 'Recommendation details are required',
           // 'joiningdate.required' => 'Joining date is required',
        ];
    }
}
