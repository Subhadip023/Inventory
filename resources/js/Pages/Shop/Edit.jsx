import CardContainer from '@/Components/UI/CardContainer';
import FormInput from '@/Components/Form/FormInput';
import WholesalePricingFields from '@/Components/Form/WholesalePricingFields';
import React from 'react';
import { Head, useForm } from '@inertiajs/react';
import storeImage from '@/Images/store.png'
import defultImgCDNs from '@/utils/defultImgCDNs';
import FormTextArea from '@/Components/Form/FormTextArea';
import FormSelect from '@/Components/Form/FormSelect';
import axios from 'axios';
import SaveButton from '@/Components/Buttons/SaveButton';
import CancelButton from '@/Components/Buttons/CancelButton';
import {Link} from '@inertiajs/react';
import create_store from '@/Images/create_store.jpg'
import DashboardLayout from '@/Layouts/DashboardLayout';
import DeleteShopForm from './Partials/DeleteShopForm';
const Create = ({store, allCountry, allState, allCity, defult_selected_country_id, defult_selected_state_id }) => {
    const createForm = useForm({
        id: store.id,
        name: store.name || '',
        shop_email: store.shop_email || '',
        shop_phone_number: store.shop_phone_number || '',
        gst_number: store.gst_number || '',
        bill_prefix: store.bill_prefix || '',
        bill_note: store.bill_note || '',
        pan_number:store.pan_number || '',
        registration_number:  store.registration_number || '',
        reg_upi_id:store.reg_upi_id || '',
        wholesale_margin: store.wholesale_margin ?? 20,
        wholesale_pricing: store.wholesale_pricing || 'mrp_less_margin',
        wholesale_markup: store.wholesale_markup ?? 10,
        pincode: store.pincode || '',
        city: store.city || '',
        state:store.state ||  defult_selected_state_id,
        country: store.country || defult_selected_country_id,
        landmark:store.landmark || '',
        street_number: store.street_number || '',
        street_name:store.street_name || '',
    });

    const editShoreImageForm=useForm({
        logo:store.logo || '',
        shop_id: store.id,
    })


    const [file, setFile] = React.useState(null);
    const [citys, setCitys] = React.useState(allCity);

    const stateValueChange = (e) => {
        const stateId = e.target.value;
        createForm.setData('state', stateId);
        axios.post(route('getCity'), {
            state_id: stateId
        }).then(res => {
            setCitys(res.data)
        })

    }

    const submit = (e) => {
        e.preventDefault();
        createForm.put(route('shops.update', store.id));
    }


    const editLogochange = (e) => {
        const file = e.target.files[0];
        setFile(URL.createObjectURL(file));
        editShoreImageForm.setData('logo', file);
    }

    const saveChangeLogo = (e) => {
        e.preventDefault();
        editShoreImageForm.post(route("editShopeImage"));
    }

    return (
       <DashboardLayout>
         <section>
            <Head title={'Edit Shop'} />

            <CardContainer className='max-w-5xl'>

                <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">Edit Shop - {store.name}</h1>
                    <div className='border-b border-gray-300 mt-5'></div>
                <form onSubmit={submit}>
                    <div className='grid w-full grid-cols-1 gap-x-10 py-5 lg:grid-cols-2 lg:px-5'>
                        <div>
                            <div className='w-fit flex items-center justify-center dark:bg-slate-500  border-2 border-gray-300 hover:border-gray-400 hover:cursor-pointer ' onClick={() => document.getElementById('logo').click()}>
                                <img 
                                className='h-32' 
                                src={
                                    file 
                                    ? file 
                                    : (store?.logo 
                                        ? '/storage/' + store.logo 
                                        : defultImgCDNs.defaultLogoCDN)
                                } 
                                alt="Shop Logo" 
                                />
                                {editShoreImageForm.errors.logo && <span className='text-xs text-red-600 dark:text-red-400'>{editShoreImageForm.errors.logo}</span>}
                                <input type="file" name="logo" id="logo" hidden onChange={editLogochange} accept='image/*' />
                            </div>
                                                            <button type='button' className=' text-green-600 dark:text-green-400' onClick={saveChangeLogo}>Change</button>

                            <div className='my-2 grid grid-cols-1 gap-x-2 sm:grid-cols-3'>

                                <FormSelect id='country' name='country' label='Country' options={allCountry} value={createForm.data.country} onChange={(e) => createForm.setData('country', e.target.value)} error={createForm.errors.country} defaultValue={defult_selected_country_id} />
                                <FormSelect id='state' name='state' label='State' options={allState} value={createForm.data.state} onChange={stateValueChange} error={createForm.errors.state} defaultValue={defult_selected_state_id} />
                                <FormSelect id='city' name='city' label='City' options={citys} value={createForm.data.city} onChange={(e) => createForm.setData('city', e.target.value)} error={createForm.errors.city} />

                            </div>

                            <div className='my-2 grid grid-cols-1 gap-x-2 sm:grid-cols-3'>
                                <FormInput id={'pincode'} label='Pincode' type='number' placeholder='Enter Pincode' value={createForm.data.pincode} onChange={(e) => createForm.setData('pincode', e.target.value)} error={createForm.errors.pincode} widht='w-full' />
                                <FormInput id={'landmark'} label='Landmark' type='text' placeholder='Enter Landmark' value={createForm.data.landmark} onChange={(e) => createForm.setData('landmark', e.target.value)} error={createForm.errors.landmark} widht='sm:col-span-2' />
                            </div>
                            <div className='my-2 grid grid-cols-1 gap-x-2 sm:grid-cols-3'>
                                <FormInput id={'street_number'} label={'House Number'} type='number' placeholder='Enter House Number' value={createForm.data.street_number} onChange={(e) => createForm.setData('street_number', e.target.value)} error={createForm.errors.street_number} widht='w-full' />
                                <FormInput id={'street_name'} label={'Street Name'} type='text' placeholder='Enter Street Name' value={createForm.data.street_name} onChange={(e) => createForm.setData('street_name', e.target.value)} error={createForm.errors.street_name} widht='sm:col-span-2' />
                            </div>


                        </div>
                        {/* First on a phone: the name matters more than the logo and address. */}
                        <div className='order-first lg:order-none'>
                            <FormInput id='name' label='Name' type='text' placeholder='Enter Shop Name' value={createForm.data.name} onChange={(e) => createForm.setData('name', e.target.value)} error={createForm.errors.name} />
                            <FormInput id='email' label='Email' type='email' placeholder='Enter Shop Email' error={createForm.errors.shop_email} value={createForm.data.shop_email} onChange={(e) => createForm.setData('shop_email', e.target.value)} />
                            <FormInput id='phone_number' label='Phone Number' type='number' placeholder='Enter Shop Phone Number' error={createForm.errors.shop_phone_number} value={createForm.data.shop_phone_number} onChange={(e) => createForm.setData('shop_phone_number', e.target.value)} />
                            <FormInput id='gst_number' label='GST Number' type='text' placeholder='Enter GST Number' error={createForm.errors.gst_number} value={createForm.data.gst_number} onChange={(e) => createForm.setData('gst_number', e.target.value)} />
                            <FormInput
                                id='bill_prefix' label='Bill prefix' placeholder='INV' maxLength={3} autoComplete='off'
                                hint={`Bill numbers look like ${createForm.data.bill_prefix || 'INV'}/26-27/0001. Bills already made keep their number. Shops that share a GSTIN need different prefixes.`}
                                value={createForm.data.bill_prefix} onChange={(e) => createForm.setData('bill_prefix', e.target.value.toUpperCase())} error={createForm.errors.bill_prefix}
                            />
                            <FormInput id='pan_number' label='PAN Number' type='text' placeholder='Enter PAN Number' error={createForm.errors.pan_number} value={createForm.data.pan_number} onChange={(e) => createForm.setData('pan_number', e.target.value)} />
                            <FormInput id='registration_number' label='Drug Licence No.' type='text' placeholder='e.g. WB/KOL/20B-12345, 21B-12346' error={createForm.errors.registration_number} value={createForm.data.registration_number} onChange={(e) => createForm.setData('registration_number', e.target.value)} />
                            <FormInput id='reg_upi_id' label='UPI ID (printed on invoices)' type='text' placeholder='e.g. shopname@okaxis' error={createForm.errors.reg_upi_id} value={createForm.data.reg_upi_id} onChange={(e) => createForm.setData('reg_upi_id', e.target.value)} />
                            <FormTextArea
                                id='bill_note' label='Bill note (your rules, printed on bills)' placeholder={'Returns accepted within 7 days, with this bill.\nCheck quantity, batch and expiry on delivery.'}
                                hint='Up to 4 lines. New bills print it; bills already made keep the note they had.'
                                value={createForm.data.bill_note} onChange={(e) => createForm.setData('bill_note', e.target.value)} error={createForm.errors.bill_note}
                            />
                            {Number(store.type) === 2 && <WholesalePricingFields form={createForm} formulaName={store.formula_name} />}
                        </div>
                    </div>

                    <div className='border-b border-gray-300 mb-5'></div>
                    <div className='flex justify-end w-full gap-x-2 lg:px-5'>
                        <SaveButton onClick={submit} >Update Shop </SaveButton>
                        <CancelButton as={Link} href={route('home')}>Cancel</CancelButton>
                    </div>
                </form>

                {store.can_delete && <DeleteShopForm store={store} className='mt-8 lg:mx-5' />}
            </CardContainer>
        </section>
       </DashboardLayout>
    );
}

export default Create;
